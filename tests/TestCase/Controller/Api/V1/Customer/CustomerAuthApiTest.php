<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Customer;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Customer authentication APIs (decision P3-D4): register, verify email, login, logout, me,
 * forgot/reset, abuse limits.
 */
class CustomerAuthApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;

    public function testRegisterVerifyLoginLogout(): void
    {
        $this->call(self::A, 'post', '/api/v1/customer/auth/register', [
            'email' => 'Cara@Shop.test', 'password' => 'Customer-Pass-123', 'first_name' => 'Cara', 'last_name' => 'C',
        ]);
        $this->assertResponseCode(202);
        $this->assertMailSentTo('cara@shop.test');
        $this->assertMailContains('http://alpha.test.local/account/verify-email#token=');
        $token = $this->lastMailedToken();
        $this->assertSame('pending_verification', $this->rows(self::A, 'SELECT status FROM customers')[0]['status']);

        // Right password, unverified email.
        $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => 'Customer-Pass-123']);
        $this->assertResponseCode(403);
        $this->assertSame('EMAIL_NOT_VERIFIED', $this->errorCode());
        // Wrong password never reveals the verification state.
        $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => 'Wrong-Pass-1234']);
        $this->assertResponseCode(401);

        $this->call(self::A, 'post', '/api/v1/customer/auth/verify-email', ['token' => $token]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'post', '/api/v1/customer/auth/verify-email', ['token' => $token]);
        $this->assertResponseCode(400);

        $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => 'Customer-Pass-123']);
        $this->assertResponseCode(200);
        $cookie = (string)$this->responseCookie('CUSTSESSID');
        $this->assertNotSame('', $cookie);
        $this->assertNull($this->responseCookie('STAFFSESSID'));
        $this->assertSame('Cara', $this->json()['data']['customer']['first_name']);

        $this->call(self::A, 'get', '/api/v1/customer/auth/me', [], ['CUSTSESSID' => $cookie]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'post', '/api/v1/customer/auth/logout', [], ['CUSTSESSID' => $cookie]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/customer/auth/me', [], ['CUSTSESSID' => $cookie]);
        $this->assertResponseCode(401);
    }

    public function testDuplicateRegistrationLooksTheSameAndSendsNothing(): void
    {
        $this->createCustomer(self::A, 'taken@shop.test');
        $this->call(self::A, 'post', '/api/v1/customer/auth/register', [
            'email' => 'taken@shop.test', 'password' => 'Customer-Pass-123', 'first_name' => 'X',
        ]);
        $this->assertResponseCode(202);
        $this->assertNoMailSent();
        $this->assertSame(1, $this->countRows(self::A, 'SELECT COUNT(*) FROM customers'));
    }

    public function testRegisterValidation(): void
    {
        $this->call(self::A, 'post', '/api/v1/customer/auth/register', ['email' => 'nope', 'password' => 'short', 'first_name' => '']);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing(['email', 'first_name', 'password'], array_keys($this->json()['error']['details']['fields']));
    }

    public function testRegisterIsRateLimited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->call(self::A, 'post', '/api/v1/customer/auth/register', [
                'email' => "c{$i}@shop.test", 'password' => 'Customer-Pass-123', 'first_name' => 'C',
            ]);
            $this->assertResponseCode(202);
        }
        $this->call(self::A, 'post', '/api/v1/customer/auth/register', [
            'email' => 'c99@shop.test', 'password' => 'Customer-Pass-123', 'first_name' => 'C',
        ]);
        $this->assertResponseCode(429);
        $this->assertHeader('Retry-After', '3600');
    }

    public function testResendVerification(): void
    {
        $this->createCustomer(self::A, 'wait@shop.test', 'pending_verification');
        $this->createCustomer(self::A, 'done@shop.test');
        $this->call(self::A, 'post', '/api/v1/customer/auth/resend-verification', ['email' => 'done@shop.test']);
        $this->assertResponseCode(202);
        $this->assertNoMailSent();
        $this->call(self::A, 'post', '/api/v1/customer/auth/resend-verification', ['email' => 'wait@shop.test']);
        $this->assertResponseCode(202);
        $this->assertMailSentTo('wait@shop.test');
    }

    public function testForgotAndReset(): void
    {
        $this->createCustomer(self::A, 'cara@shop.test');
        $cookie = $this->loginCustomer(self::A, 'cara@shop.test');
        $this->call(self::A, 'post', '/api/v1/customer/auth/password/forgot', ['email' => 'cara@shop.test']);
        $this->assertResponseCode(202);
        $this->assertMailContains('http://alpha.test.local/account/reset-password#token=');
        $token = $this->lastMailedToken();
        $this->call(self::A, 'post', '/api/v1/customer/auth/password/reset', ['token' => $token, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/customer/auth/me', [], ['CUSTSESSID' => $cookie]);
        $this->assertResponseCode(401, 'reset signs the customer out everywhere');
        $this->call(self::A, 'post', '/api/v1/customer/auth/password/reset', ['token' => $token, 'password' => 'Brand-New-Pass-2']);
        $this->assertResponseCode(400);
    }

    public function testCustomerLockout(): void
    {
        $this->createCustomer(self::A, 'cara@shop.test');
        for ($i = 0; $i < 5; $i++) {
            $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => 'Wrong-Pass-1234']);
        }
        $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'customer.login.locked'"));
    }

    public function testCustomerSessionCookiePersistsAndIsHostOnly(): void
    {
        $this->createCustomer(self::A, 'cara@shop.test');
        $this->loginCustomer(self::A, 'cara@shop.test');
        $cookie = $this->_response->getCookie('CUSTSESSID');
        $this->assertTrue($cookie['httponly']);
        $this->assertSame('', $cookie['domain']);
        $this->assertGreaterThan(time() + 29 * 86400, (int)$cookie['expires']);
    }
}
