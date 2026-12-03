<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use Cake\Cache\Cache;

/**
 * Store-admin authentication against a real tenant database: login, sessions, CSRF, lockout,
 * IP limit, logout, invitation, forgot/reset (single use, time-limited), password change.
 */
class StaffAuthApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;

    public function testLoginMeLogout(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $cookie = $this->loginStaff(self::A, 'Owner@Alpha.test ');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $cookie);
        $set = $this->_response->getCookie('STAFFSESSID');
        $this->assertTrue($set['httponly']);
        $this->assertSame('', $set['domain'], 'session cookie must be host-only');
        $this->assertSame('Lax', $set['samesite']);
        $user = $this->json()['data']['user'];
        $this->assertSame('super_admin', $user['role']['code']);
        $this->assertContains('staff.manage', $user['permissions']);
        $this->assertArrayNotHasKey('session', $user);
        $this->assertStringNotContainsString('argon2', (string)$this->_response->getBody());

        // Only the hash of the cookie value is stored.
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM staff_sessions WHERE id = '" . hash('sha256', $cookie) . "'"));

        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(200);
        $this->assertSame('owner@alpha.test', $this->json()['data']['user']['email']);

        $this->call(self::A, 'post', '/api/v1/admin/auth/logout', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(200);
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_sessions'));
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(401);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'staff.logout'"));
    }

    public function testProtectedEndpointsNeedASession(): void
    {
        foreach (
            [
                ['get', '/api/v1/admin/auth/me'], ['post', '/api/v1/admin/auth/logout'],
                ['post', '/api/v1/admin/auth/password/change'], ['get', '/api/v1/admin/staff'],
                ['post', '/api/v1/admin/staff'], ['get', '/api/v1/admin/roles'], ['get', '/api/v1/admin/audit-events'],
                ['patch', '/api/v1/admin/staff/00000000-0000-0000-0000-000000000000'],
            ] as [$method, $path]
        ) {
            $this->call(self::A, $method, $path, [], ['STAFFSESSID' => str_repeat('x', 43)]);
            $this->assertResponseCode(401, "{$method} {$path}");
            $this->assertSame('UNAUTHENTICATED', $this->errorCode());
        }
    }

    public function testLoginFailuresLookTheSame(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->createStaff(self::A, 'off@alpha.test', 'store_manager', 'disabled');
        $this->createStaff(self::A, 'new@alpha.test', 'store_manager', 'invited', null);
        $messages = [];
        foreach (
            [
                ['nobody@alpha.test', self::PASSWORD], ['owner@alpha.test', 'wrong-password-1'],
                ['off@alpha.test', self::PASSWORD], ['new@alpha.test', self::PASSWORD], ['', ''],
            ] as [$email, $password]
        ) {
            $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => $email, 'password' => $password]);
            $this->assertResponseCode(401, $email);
            $this->assertSame('INVALID_CREDENTIALS', $this->errorCode());
            $messages[] = $this->json()['error']['message'];
            $this->assertNull($this->responseCookie('STAFFSESSID'));
        }
        $this->assertCount(1, array_unique($messages));
        $this->assertSame(5, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'staff.login.failed'"));
    }

    public function testCsrfIsRequiredOnLoginAndUnsafeCalls(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => self::PASSWORD], [], false);
        $this->assertResponseCode(403);
        $this->assertSame('CSRF_TOKEN_MISMATCH', $this->errorCode());

        $cookie = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/logout', [], ['STAFFSESSID' => $cookie], false);
        $this->assertResponseCode(403);
        $this->assertSame('CSRF_TOKEN_MISMATCH', $this->errorCode());

        // Wrong token: cookie and header do not match.
        $this->_request = [];
        $this->_csrfToken = false;
        $this->cookie('csrfToken', str_repeat('a', 80));
        $this->cookie('STAFFSESSID', $cookie);
        $this->configRequest(['headers' => ['X-CSRF-Token' => str_repeat('b', 80), 'Content-Type' => 'application/json'], 'input' => '{}']);
        $this->post('http://' . $this->stores[self::A]['host'] . '/api/v1/admin/auth/logout');
        $this->assertResponseCode(403);
    }

    public function testSessionIdRotatesOnEveryLogin(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $first = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => self::PASSWORD], ['STAFFSESSID' => $first]);
        $second = (string)$this->responseCookie('STAFFSESSID');
        $this->assertNotSame($first, $second);
        // The browser's previous session is gone.
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $first]);
        $this->assertResponseCode(401);
    }

    public function testIdleAndAbsoluteTimeouts(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $cookie = $this->loginStaff(self::A, 'owner@alpha.test');

        $this->travel(1700);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(200, 'activity within 30 min keeps the session');
        $this->travel(1700);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(200, 'sliding idle expiry');
        $this->travel(1801);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(401, '30 min idle ends the session');
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_sessions'));

        // Absolute lifetime: active every 28 min, still signed out after 12 h.
        $cookie = $this->loginStaff(self::A, 'owner@alpha.test');
        $elapsed = 0;
        while ($elapsed + 1700 < 43200) {
            $this->travel(1700);
            $elapsed += 1700;
            $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
            $this->assertResponseCode(200, "still signed in after {$elapsed} s");
        }
        $this->travel(43200 - $elapsed);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
        $this->assertResponseCode(401, '12 h absolute lifetime ends the session');
    }

    public function testAccountLockoutAfterFiveFailuresEvenWithTheRightPassword(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        for ($i = 0; $i < 5; $i++) {
            $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => 'wrong-password-1']);
            $this->assertResponseCode(401);
        }
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);
        $this->assertSame('INVALID_CREDENTIALS', $this->errorCode());
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'staff.login.locked'"));

        $this->travel(901);
        $this->loginStaff(self::A, 'owner@alpha.test');
        $this->assertSame(0, $this->countRows(self::A, 'SELECT failed_logins FROM staff_users'));
    }

    public function testLockDoublesOnRepeat(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        foreach ([900, 1800] as $expected) {
            for ($i = 0; $i < 5; $i++) {
                $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => 'wrong-password-1']);
            }
            $row = $this->rows(self::A, "SELECT metadata FROM audit_events WHERE action = 'staff.login.locked' ORDER BY id DESC LIMIT 1")[0];
            $this->assertSame($expected, json_decode((string)$row['metadata'], true)['locked_seconds']);
            $this->travel($expected + 1);
            Cache::clear('rate_limit');
        }
    }

    public function testIpRateLimitGives429WithRetryAfter(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => "u{$i}@alpha.test", 'password' => 'wrong-password-1']);
            $this->assertResponseCode(401);
        }
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'any@alpha.test', 'password' => 'x']);
        $this->assertResponseCode(429);
        $this->assertSame('RATE_LIMITED', $this->errorCode());
        $this->assertHeader('Retry-After', '900');
    }

    public function testInvitationAcceptIsSingleUseAndActivates(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->ensureRole(self::A, 'catalog_manager');
        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'cat@alpha.test', 'name' => 'Cat', 'role_code' => 'catalog_manager'], ['STAFFSESSID' => $owner]);
        $this->assertResponseCode(201);
        $this->assertMailSentTo('cat@alpha.test');
        $this->assertMailContains('http://alpha.test.local/admin/accept-invitation#token=');
        $token = $this->lastMailedToken();
        $this->assertSame(0, $this->countRows(self::A, "SELECT COUNT(*) FROM staff_auth_tokens WHERE token_hash = '{$token}'"));
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM staff_auth_tokens WHERE token_hash = '" . hash('sha256', $token) . "'"));

        // Weak password: rejected, token still usable.
        $this->call(self::A, 'post', '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => 'short']);
        $this->assertResponseCode(422);
        $this->call(self::A, 'post', '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => 'Mango-Password-123', 'name' => 'Cat Manager']);
        $this->assertResponseCode(200);
        $this->assertSame('active', $this->json()['data']['user']['status']);
        $this->call(self::A, 'post', '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => 'Mango-Password-123']);
        $this->assertResponseCode(400);
        $this->assertSame('INVALID_TOKEN', $this->errorCode());

        $this->loginStaff(self::A, 'cat@alpha.test', 'Mango-Password-123');
        $this->assertSame('Cat Manager', $this->json()['data']['user']['name']);
        $this->assertSame(['account.self'], $this->json()['data']['user']['permissions']);
    }

    public function testInvitationExpiresAfter72Hours(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->ensureRole(self::A, 'store_manager');
        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'late@alpha.test', 'name' => 'Late', 'role_code' => 'store_manager'], ['STAFFSESSID' => $owner]);
        $token = $this->lastMailedToken();
        $this->travel(72 * 3600 + 1);
        $this->call(self::A, 'post', '/api/v1/admin/auth/invitation/accept', ['token' => $token, 'password' => 'Late-Password-123']);
        $this->assertResponseCode(400);
        $this->assertSame('INVALID_TOKEN', $this->errorCode());
    }

    public function testForgotAndResetPassword(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $other = $this->loginStaff(self::A, 'owner@alpha.test');

        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'nobody@alpha.test']);
        $this->assertResponseCode(202);
        $unknownMessage = $this->json()['data']['message'];
        $this->assertNoMailSent();

        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $this->assertResponseCode(202);
        $this->assertSame($unknownMessage, $this->json()['data']['message']);
        $this->assertMailContains('http://alpha.test.local/admin/reset-password#token=');
        $first = $this->lastMailedToken();

        // A newer request invalidates the older link.
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $second = $this->lastMailedToken();
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $first, 'password' => 'New-Password-4567']);
        $this->assertResponseCode(400);

        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $second, 'password' => 'New-Password-4567']);
        $this->assertResponseCode(200);
        $this->assertMailSentTo('owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $second, 'password' => 'Again-Password-4567']);
        $this->assertResponseCode(400, 'single use');

        // Signed out everywhere; old password gone.
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $other]);
        $this->assertResponseCode(401);
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);
        $this->loginStaff(self::A, 'owner@alpha.test', 'New-Password-4567');
    }

    public function testResetLinkExpiresAfter60Minutes(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $token = $this->lastMailedToken();
        $this->travel(3601);
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $token, 'password' => 'New-Password-4567']);
        $this->assertResponseCode(400);
        $this->assertSame('INVALID_TOKEN', $this->errorCode());
    }

    public function testForgotIsRateLimitedPerEmailSilently(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        for ($i = 0; $i < 4; $i++) {
            $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
            $this->assertResponseCode(202);
        }
        $this->assertSame(3, $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_auth_tokens'));
    }

    public function testChangePasswordKeepsOnlyThisSession(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $other = $this->loginStaff(self::A, 'owner@alpha.test');
        $mine = $this->loginStaff(self::A, 'owner@alpha.test');

        $this->call(self::A, 'post', '/api/v1/admin/auth/password/change', ['current_password' => 'wrong', 'password' => 'New-Password-4567'], ['STAFFSESSID' => $mine]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/change', ['current_password' => self::PASSWORD, 'password' => 'New-Password-4567'], ['STAFFSESSID' => $mine]);
        $this->assertResponseCode(200);

        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $mine]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $other]);
        $this->assertResponseCode(401);
    }

    public function testNoSecretsInAuditLog(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->loginStaff(self::A, 'owner@alpha.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $token = $this->lastMailedToken();
        $dump = json_encode($this->rows(self::A, 'SELECT * FROM audit_events'), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString(self::PASSWORD, $dump);
        $this->assertStringNotContainsString($token, $dump);
        $this->assertStringNotContainsString('argon2', $dump);
    }

    public function testNoAuthRoutesOnThePlatformHost(): void
    {
        $this->_request = [];
        $this->enableCsrfToken();
        $this->post('/api/v1/admin/auth/login');
        $this->assertResponseCode(404);
        $this->get('/api/v1/customer/auth/me');
        $this->assertResponseCode(404);
    }
}
