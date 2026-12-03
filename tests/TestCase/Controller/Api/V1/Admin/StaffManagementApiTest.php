<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Auth\Permission;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Only the Super Admin (Owner) can see or change store admins, roles and the audit log
 * (decision P3-D5); positive and negative authorization; the store-admin rules.
 */
class StaffManagementApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    public function testEveryOtherRoleIsForbiddenFromStoreAdminManagement(): void
    {
        $target = $this->createStaff(self::A, 'target@alpha.test', 'store_manager');
        // Store-defined roles (Addendum B), even one given every non-reserved permission.
        $this->ensureRole(self::A, 'custom_everything', array_values(array_filter(
            Permission::all(),
            fn(string $p) => !Permission::isReserved($p),
        )));
        foreach (['store_manager', 'catalog_manager', 'custom_everything'] as $role) {
            $this->createStaff(self::A, "{$role}@alpha.test", $role);
            $cookie = $this->loginStaff(self::A, "{$role}@alpha.test");
            foreach (
                [
                    ['get', '/api/v1/admin/staff', []],
                    ['post', '/api/v1/admin/staff', ['email' => 'x@alpha.test', 'name' => 'X', 'role_code' => 'store_manager']],
                    ['patch', "/api/v1/admin/staff/{$target['uuid']}", ['status' => 'disabled']],
                    ['post', "/api/v1/admin/staff/{$target['uuid']}/resend-invitation", []],
                    ['get', '/api/v1/admin/roles', []],
                    ['get', '/api/v1/admin/audit-events', []],
                ] as [$method, $path, $body]
            ) {
                $this->call(self::A, $method, $path, $body, ['STAFFSESSID' => $cookie]);
                $this->assertResponseCode(403, "{$role}: {$method} {$path}");
                $this->assertSame('FORBIDDEN', $this->errorCode());
            }
            // Their own account still works.
            $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $cookie]);
            $this->assertResponseCode(200);
        }
        $this->assertSame('active', $this->rows(self::A, "SELECT status FROM staff_users WHERE uuid = '{$target['uuid']}'")[0]['status']);
        $this->assertSame(0, $this->countRows(self::A, "SELECT COUNT(*) FROM staff_users WHERE email = 'x@alpha.test'"));
    }

    public function testSuperAdminManagesStoreAdmins(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/roles', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertCount(1, $this->json()['data'], 'a new store has only the Super Admin role');
        foreach (['sales_manager', 'finance_manager'] as $role) {
            $this->ensureRole(self::A, $role);
        }

        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'Sam@Alpha.test', 'name' => 'Sam', 'role_code' => 'sales_manager'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $sam = $this->json()['data'];
        $this->assertSame(['sam@alpha.test', 'invited', 'sales_manager'], [$sam['email'], $sam['status'], $sam['role']['code']]);
        $this->assertArrayNotHasKey('password_hash', $sam);
        $this->assertMailSentTo('sam@alpha.test');

        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'sam@alpha.test', 'name' => 'Sam', 'role_code' => 'sales_manager'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'bad', 'name' => '', 'role_code' => 'nope'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing(['email', 'name', 'role_code'], array_keys($this->json()['error']['details']['fields']));

        $this->call(self::A, 'post', "/api/v1/admin/staff/{$sam['uuid']}/resend-invitation", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);

        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$sam['uuid']}", ['role_code' => 'finance_manager'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame('finance_manager', $this->json()['data']['role']['code']);

        $this->call(self::A, 'get', '/api/v1/admin/staff?status=invited', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(['sam@alpha.test'], array_column($this->json()['data'], 'email'));
        $this->assertSame(1, $this->json()['meta']['pagination']['total']);

        $this->call(self::A, 'get', '/api/v1/admin/audit-events?action=staff.', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $actions = array_column($this->json()['data'], 'action');
        foreach (['staff.invited', 'staff.invitation_resent', 'staff.role_changed'] as $action) {
            $this->assertContains($action, $actions);
        }
        $this->assertSame('staff', $this->json()['data'][0]['actor_type']);
    }

    public function testDisableSignsTheAdminOutAndBlocksLogin(): void
    {
        $manager = $this->createStaff(self::A, 'manager@alpha.test', 'store_manager');
        $managerCookie = $this->loginStaff(self::A, 'manager@alpha.test');

        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$manager['uuid']}", ['status' => 'disabled'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $managerCookie]);
        $this->assertResponseCode(401);
        $this->call(self::A, 'post', '/api/v1/admin/auth/login', ['email' => 'manager@alpha.test', 'password' => self::PASSWORD]);
        $this->assertResponseCode(401);

        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$manager['uuid']}", ['status' => 'active'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->loginStaff(self::A, 'manager@alpha.test');
    }

    public function testRoleChangeSignsTheAdminOut(): void
    {
        $manager = $this->createStaff(self::A, 'manager@alpha.test', 'store_manager');
        $managerCookie = $this->loginStaff(self::A, 'manager@alpha.test');
        $this->ensureRole(self::A, 'content_manager');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$manager['uuid']}", ['role_code' => 'content_manager'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $managerCookie]);
        $this->assertResponseCode(401);
    }

    public function testNobodyChangesTheirOwnRoleOrStatus(): void
    {
        $me = $this->rows(self::A, "SELECT uuid FROM staff_users WHERE email = 'owner@alpha.test'")[0]['uuid'];
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$me}", ['status' => 'disabled'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(403);
        $this->ensureRole(self::A, 'store_manager');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$me}", ['role_code' => 'store_manager'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(403);
    }

    public function testTheLastSuperAdminIsProtected(): void
    {
        $second = $this->createStaff(self::A, 'second@alpha.test');
        $secondCookie = $this->loginStaff(self::A, 'second@alpha.test');
        $owner = $this->rows(self::A, "SELECT uuid FROM staff_users WHERE email = 'owner@alpha.test'")[0]['uuid'];

        // Two Super Admins: one may demote the other.
        $this->ensureRole(self::A, 'store_administrator');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$owner}", ['role_code' => 'store_administrator'], ['STAFFSESSID' => $secondCookie]);
        $this->assertResponseCode(200);

        // Now "second" is the only one left; nobody can remove it (it cannot change itself either).
        $this->createStaff(self::A, 'third@alpha.test', 'store_manager');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$second['uuid']}", ['status' => 'disabled'], ['STAFFSESSID' => $secondCookie]);
        $this->assertResponseCode(403);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM staff_users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'super_admin' AND u.status = 'active'"));
    }

    public function testValidationOfChanges(): void
    {
        $manager = $this->createStaff(self::A, 'manager@alpha.test', 'store_manager');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$manager['uuid']}", ['status' => 'deleted'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$manager['uuid']}", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'patch', '/api/v1/admin/staff/00000000-0000-0000-0000-000000000000', ['status' => 'disabled'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
        $this->call(self::A, 'post', "/api/v1/admin/staff/{$manager['uuid']}/resend-invitation", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409, 'only invited admins get an invitation again');
    }
}
