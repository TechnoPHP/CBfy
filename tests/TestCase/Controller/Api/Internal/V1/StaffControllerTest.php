<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\Internal\V1;

use App\Middleware\RequestSignatureMiddleware;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use Cake\Core\Configure;

/**
 * Platform super admin -> store admins of any store (decision P3-D5; interim design P3-D7),
 * plus the Owner invitation in the signed setup call (decision P3-D2).
 */
class StaffControllerTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;

    protected array $fixtures = ['app.Tenants', 'app.TenantDomains', 'app.IdempotencyKeys'];

    /**
     * @param string $method GET|POST|PATCH.
     * @param string $path Path (platform host).
     * @param array<string, mixed>|null $body Body.
     * @param string|null $actor X-Platform-Actor (null = not sent).
     * @param string $host Host.
     * @param string|null $signedActor Actor value used for the signature (tamper tests).
     * @return void
     */
    private function platform(
        string $method,
        string $path,
        ?array $body = null,
        ?string $actor = '42',
        string $host = 'localhost',
        ?string $signedActor = null,
    ): void {
        $raw = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR);
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $secret = RequestSignatureMiddleware::parseKeys((string)Configure::read('Tenancy.registryPushKeys'))['test-key'];
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-Signature-Key-Id' => 'test-key',
            'X-Signature-Timestamp' => $ts,
            'X-Signature-Nonce' => $nonce,
            'X-Signature' => RequestSignatureMiddleware::sign(
                $secret,
                RequestSignatureMiddleware::canonical($method, $path, $ts, $nonce, $raw, $signedActor ?? $actor),
            ),
        ];
        if ($actor !== null) {
            $headers['X-Platform-Actor'] = $actor;
        }
        $this->_request = [];
        $this->_cookie = [];
        $this->configRequest(['headers' => $headers, 'input' => $raw]);
        $url = "http://{$host}{$path}";
        match ($method) {
            'GET' => $this->get($url),
            'POST' => $this->post($url),
            'PATCH' => $this->patch($url),
            'DELETE' => $this->delete($url),
        };
    }

    private function base(): string
    {
        return '/api/internal/v1/tenants/' . $this->stores[self::A]['uuid'];
    }

    public function testPlatformSuperAdminManagesRolesWithTheSameRules(): void
    {
        $pdo = TestTenants::pdo(self::A);
        $pdo->exec('DELETE FROM roles WHERE is_system = 0');

        $this->platform('GET', $this->base() . '/permissions');
        $this->assertResponseCode(200);
        $this->assertContains('roles.manage', array_column($this->json()['data'], 'code'));

        $this->platform('POST', $this->base() . '/roles', ['name' => 'Packers', 'permissions' => ['account.self']]);
        $this->assertResponseCode(201);
        $this->assertSame('custom_packers', $this->json()['data']['code']);

        $this->platform('POST', $this->base() . '/roles', ['name' => 'Bad', 'permissions' => ['staff.manage']]);
        $this->assertResponseCode(422, 'reserved permissions stay Super Admin only');
        $this->platform('PATCH', $this->base() . '/roles/super_admin', ['permissions' => []]);
        $this->assertResponseCode(422, 'Super Admin locked');

        $this->platform('PATCH', $this->base() . '/roles/custom_packers', ['name' => 'Packing team']);
        $this->assertResponseCode(200);
        $this->platform('DELETE', $this->base() . '/roles/custom_packers');
        $this->assertResponseCode(200);

        $this->assertSame(
            [
                ['actor_type' => 'platform', 'actor_ref' => '42', 'action' => 'role.created'],
                ['actor_type' => 'platform', 'actor_ref' => '42', 'action' => 'role.updated'],
                ['actor_type' => 'platform', 'actor_ref' => '42', 'action' => 'role.deleted'],
            ],
            $this->rows(self::A, "SELECT actor_type, actor_ref, action FROM audit_events WHERE action LIKE 'role.%' ORDER BY id"),
        );

        $this->platform('DELETE', $this->base() . '/roles/store_manager', null, null);
        $this->assertResponseCode(401, 'actor required');
    }

    public function testPlatformSuperAdminManagesStoreAdminsAndIsAudited(): void
    {
        $this->platform('GET', $this->base() . '/roles');
        $this->assertResponseCode(200);
        $this->assertSame('super_admin', $this->json()['data'][0]['code']);

        $this->platform('POST', $this->base() . '/staff', ['email' => 'boss@alpha.test', 'name' => 'Boss', 'role_code' => 'super_admin']);
        $this->assertResponseCode(201);
        $boss = $this->json()['data'];
        $this->assertMailSentTo('boss@alpha.test');
        $this->assertMailContains('http://alpha.test.local/admin/accept-invitation#token=');

        $this->platform('GET', $this->base() . '/staff');
        $this->assertResponseCode(200);
        $this->assertSame(['boss@alpha.test'], array_column($this->json()['data'], 'email'));
        $this->assertStringNotContainsString('password', (string)$this->_response->getBody());

        $this->platform('POST', $this->base() . "/staff/{$boss['uuid']}/resend-invitation");
        $this->assertResponseCode(200);

        $audit = $this->rows(self::A, 'SELECT actor_type, actor_ref, action FROM audit_events ORDER BY id');
        $this->assertSame(
            [
                ['actor_type' => 'platform', 'actor_ref' => '42', 'action' => 'staff.invited'],
                ['actor_type' => 'platform', 'actor_ref' => '42', 'action' => 'staff.invitation_resent'],
            ],
            $audit,
        );
    }

    public function testTheLastSuperAdminRuleAppliesToThePlatformToo(): void
    {
        $owner = $this->createStaff(self::A, 'owner@alpha.test');
        $this->platform('PATCH', $this->base() . "/staff/{$owner['uuid']}", ['status' => 'disabled']);
        $this->assertResponseCode(409);
        $this->ensureRole(self::A, 'store_manager');
        $this->platform('PATCH', $this->base() . "/staff/{$owner['uuid']}", ['role_code' => 'store_manager']);
        $this->assertResponseCode(409);

        $this->createStaff(self::A, 'second@alpha.test');
        $this->platform('PATCH', $this->base() . "/staff/{$owner['uuid']}", ['status' => 'disabled']);
        $this->assertResponseCode(200);
        $this->assertSame('disabled', $this->json()['data']['status']);
    }

    public function testActorIsRequiredAndCoveredByTheSignature(): void
    {
        $this->platform('GET', $this->base() . '/staff', null, null);
        $this->assertResponseCode(401);

        // Header changed after signing.
        $this->platform('GET', $this->base() . '/staff', null, '999', 'localhost', '42');
        $this->assertResponseCode(401);
        $this->assertSame('INVALID_SIGNATURE', $this->errorCode());

        // Header added to a request signed without it.
        $this->platform('GET', $this->base() . '/staff', null, '42', 'localhost', '');
        $this->assertResponseCode(401);
        $this->assertSame('INVALID_SIGNATURE', $this->errorCode());
    }

    public function testNotOnStoreHostsAndNotForUnknownStores(): void
    {
        $this->platform('GET', $this->base() . '/staff', null, '42', $this->stores[self::A]['host']);
        $this->assertResponseCode(404);
        $this->platform('GET', '/api/internal/v1/tenants/no-such-store/staff');
        $this->assertResponseCode(404);
    }

    public function testSetupInvitesTheOwnerOnceAndRetriesAreSafe(): void
    {
        $body = ['owner' => ['name' => 'Olive Owner', 'email' => 'Olive@Alpha.test']];
        $this->platform('POST', $this->base() . '/setup', $body, null);
        $this->assertResponseCode(200);
        $this->assertSame(['result' => 'migrated', 'owner' => 'invited'], $this->json()['data']);
        $this->assertMailSentTo('olive@alpha.test');
        $this->assertMailContains('Super Admin (Owner)');
        $this->assertSame(
            [['email' => 'olive@alpha.test', 'status' => 'invited', 'code' => 'super_admin']],
            $this->rows(self::A, 'SELECT u.email, u.status, r.code FROM staff_users u JOIN roles r ON r.id = u.role_id'),
        );
        $this->assertSame('system', $this->rows(self::A, "SELECT actor_type FROM audit_events WHERE action = 'staff.invited'")[0]['actor_type']);

        $this->platform('POST', $this->base() . '/setup', ['owner' => ['name' => 'Someone Else', 'email' => 'else@alpha.test']], null);
        $this->assertResponseCode(200);
        $this->assertSame('exists', $this->json()['data']['owner']);
        $this->assertSame(1, $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_users'));
    }

    public function testSetupInvitesTheOwnerWhileTheStoreIsStillProvisioning(): void
    {
        TestTenants::register(self::A, 'provisioning', 2);
        $this->platform('POST', $this->base() . '/setup', ['owner' => ['name' => 'Olive', 'email' => 'olive@alpha.test']], null);
        $this->assertResponseCode(200);
        $this->assertSame('invited', $this->json()['data']['owner']);
    }

    public function testInvalidOwnerNeverFailsTheSetup(): void
    {
        $this->platform('POST', $this->base() . '/setup', ['owner' => ['name' => '', 'email' => 'not-an-email']], null);
        $this->assertResponseCode(200);
        $this->assertSame(['result' => 'migrated', 'owner' => 'invalid'], $this->json()['data']);
    }
}
