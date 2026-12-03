<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Acceptance criteria:
 * - store admins and customers are fully separate (decision P3-D6)
 * - users of store A cannot authenticate into or access store B (real tnt_testalpha/tnt_testbeta)
 */
class AuthSeparationAndIsolationTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;
    private const B = TestTenants::BETA;

    public function testAdminSessionGivesNothingOnCustomerRoutesAndTheReverse(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->createCustomer(self::A, 'cara@shop.test');
        $staff = $this->loginStaff(self::A, 'owner@alpha.test');
        $customer = $this->loginCustomer(self::A, 'cara@shop.test');

        // Right value, wrong cookie name.
        $this->call(self::A, 'get', '/api/v1/customer/auth/me', [], ['STAFFSESSID' => $staff, 'CUSTSESSID' => $staff]);
        $this->assertResponseCode(401);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['CUSTSESSID' => $customer, 'STAFFSESSID' => $customer]);
        $this->assertResponseCode(401);
        $this->call(self::A, 'get', '/api/v1/admin/staff', [], ['STAFFSESSID' => $customer]);
        $this->assertResponseCode(401);

        // Both sessions together: each route sees only its own.
        $both = ['STAFFSESSID' => $staff, 'CUSTSESSID' => $customer];
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], $both);
        $this->assertSame('owner@alpha.test', $this->json()['data']['user']['email']);
        $this->call(self::A, 'get', '/api/v1/customer/auth/me', [], $both);
        $this->assertSame('cara@shop.test', $this->json()['data']['customer']['email']);
    }

    public function testRoutesOnlyWriteTheirOwnSessionTable(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->createCustomer(self::A, 'cara@shop.test');
        $this->loginStaff(self::A, 'owner@alpha.test');
        $this->assertSame([1, 0], [
            $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_sessions'),
            $this->countRows(self::A, 'SELECT COUNT(*) FROM customer_sessions'),
        ]);
        $this->loginCustomer(self::A, 'cara@shop.test');
        $this->assertSame([1, 1], [
            $this->countRows(self::A, 'SELECT COUNT(*) FROM staff_sessions'),
            $this->countRows(self::A, 'SELECT COUNT(*) FROM customer_sessions'),
        ]);
    }

    public function testTokensOfOneSideAreRejectedByTheOther(): void
    {
        $this->createStaff(self::A, 'same@shop.test');
        $this->createCustomer(self::A, 'same@shop.test');

        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'same@shop.test']);
        $staffToken = $this->lastMailedToken();
        $this->call(self::A, 'post', '/api/v1/customer/auth/password/reset', ['token' => $staffToken, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(400);
        $this->assertSame('INVALID_TOKEN', $this->errorCode());

        $this->call(self::A, 'post', '/api/v1/customer/auth/password/forgot', ['email' => 'same@shop.test']);
        $customerToken = $this->lastMailedToken();
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $customerToken, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(400);
        $this->call(self::A, 'post', '/api/v1/admin/auth/invitation/accept', ['token' => $customerToken, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(400);

        // Each still works on its own side.
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $staffToken, 'password' => 'Staff-New-Pass-1']);
        $this->assertResponseCode(200);
        $this->call(self::A, 'post', '/api/v1/customer/auth/password/reset', ['token' => $customerToken, 'password' => 'Cust-New-Pass-1']);
        $this->assertResponseCode(200);
    }

    public function testSameEmailIsTwoIndependentAccounts(): void
    {
        $this->createStaff(self::A, 'same@shop.test');
        $this->createCustomer(self::A, 'same@shop.test');
        $this->loginStaff(self::A, 'same@shop.test');
        $this->loginCustomer(self::A, 'same@shop.test');

        // Locking the customer account does not lock the store admin, and the IP buckets are separate.
        for ($i = 0; $i < 20; $i++) {
            $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'same@shop.test', 'password' => 'Wrong-Pass-1234']);
        }
        $this->call(self::A, 'post', '/api/v1/customer/auth/login', ['email' => 'same@shop.test', 'password' => self::PASSWORD]);
        $this->assertContains($this->_response->getStatusCode(), [401, 429]);
        $this->loginStaff(self::A, 'same@shop.test');
    }

    public function testStoreACredentialsDoNotWorkOnStoreB(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->createCustomer(self::A, 'cara@shop.test');
        $this->call(self::B, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@alpha.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);
        $this->call(self::B, 'post', '/api/v1/customer/auth/login', ['email' => 'cara@shop.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);
    }

    public function testStoreASessionsAreMeaninglessOnStoreB(): void
    {
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->createCustomer(self::A, 'cara@shop.test');
        $staff = $this->loginStaff(self::A, 'owner@alpha.test');
        $customer = $this->loginCustomer(self::A, 'cara@shop.test');

        $this->call(self::B, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $staff]);
        $this->assertResponseCode(401);
        $this->call(self::B, 'get', '/api/v1/admin/staff', [], ['STAFFSESSID' => $staff]);
        $this->assertResponseCode(401);
        $this->call(self::B, 'get', '/api/v1/customer/auth/me', [], ['CUSTSESSID' => $customer]);
        $this->assertResponseCode(401);

        // Even a copied session row is refused: it is bound to store A's uuid.
        $row = $this->rows(self::A, 'SELECT * FROM staff_sessions')[0];
        $b = $this->createStaff(self::B, 'owner@beta.test');
        TestTenants::pdo(self::B)->prepare(
            'INSERT INTO staff_sessions (id, staff_user_id, tenant_uuid, expires, absolute_expires, created, modified) VALUES (?, ?, ?, ?, ?, ?, ?)',
        )->execute([$row['id'], $b['id'], $row['tenant_uuid'], $row['expires'], $row['absolute_expires'], $row['created'], $row['modified']]);
        $this->call(self::B, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $staff]);
        $this->assertResponseCode(401);
    }

    public function testStoreAResetTokenIsRejectedOnStoreB(): void
    {
        $this->createStaff(self::A, 'owner@shop.test');
        $this->createStaff(self::B, 'owner@shop.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@shop.test']);
        $token = $this->lastMailedToken();
        $this->call(self::B, 'post', '/api/v1/admin/auth/password/reset', ['token' => $token, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(400);
        $this->assertSame('INVALID_TOKEN', $this->errorCode());
        // Store B's account is untouched; store A's token still works on A.
        $this->loginStaff(self::B, 'owner@shop.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/reset', ['token' => $token, 'password' => 'Brand-New-Pass-1']);
        $this->assertResponseCode(200);
    }

    public function testSameEmailInTwoStoresIsTwoUsers(): void
    {
        $this->createStaff(self::A, 'owner@shop.test');
        $this->createStaff(self::B, 'owner@shop.test', 'super_admin', 'active', 'Beta-Password-99');
        $this->loginStaff(self::A, 'owner@shop.test');
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'owner@shop.test', 'password' => 'Beta-Password-99']);
        $this->assertResponseCode(401);
        $this->loginStaff(self::B, 'owner@shop.test', 'Beta-Password-99');
    }
}
