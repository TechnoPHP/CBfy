<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Auth\Permission;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantMigrator;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Role management by the store's Super Admin (Phase 03 Addenda A and B): Super Admin is the only
 * built-in role; every other role is created by the Super Admin, given permissions and assigned to
 * store admins (decisions P3-D10, P3-D12, P3-D13).
 */
class RoleManagementApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    private function migrate(): void
    {
        $record = TenancyFactory::registry()->findByUuid($this->stores[self::A]['uuid']);
        assert($record !== null);
        (new TenantMigrator(TenancyFactory::cipher()))->migrate($record);
    }

    /**
     * @param list<string> $permissions
     * @return array<string, mixed>
     */
    private function create(string $name, array $permissions = ['account.self']): array
    {
        $this->call(self::A, 'post', '/api/v1/admin/roles', ['name' => $name, 'permissions' => $permissions], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);

        return $this->json()['data'];
    }

    public function testANewStoreHasOnlyTheSuperAdminRole(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/roles', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $roles = $this->json()['data'];
        $this->assertCount(1, $roles);
        $this->assertSame(['super_admin', true, true, 1], [
            $roles[0]['code'], $roles[0]['is_system'], $roles[0]['is_locked'], $roles[0]['staff_count'],
        ]);
        $this->assertEqualsCanonicalizing(Permission::all(), $roles[0]['permissions']);
        $this->assertArrayNotHasKey('is_customized', $roles[0]);
    }

    public function testListsThePermissionCatalog(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/permissions', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $catalog = array_column($this->json()['data'], null, 'code');
        $this->assertSame('Own account', $catalog['account.self']['label']);
        $this->assertFalse($catalog['account.self']['reserved']);
        foreach (Permission::RESERVED as $code) {
            $this->assertTrue($catalog[$code]['reserved'], $code);
        }
    }

    public function testCreateAssignRenameAndDeleteARole(): void
    {
        $role = $this->create('Night Shift');
        $this->assertSame(['custom_night_shift', false, false, ['account.self']], [
            $role['code'], $role['is_system'], $role['is_locked'], $role['permissions'],
        ]);

        // Assign it: invite a store admin into the role, or move an existing admin to it.
        $this->call(self::A, 'post', '/api/v1/admin/staff', ['email' => 'n@alpha.test', 'name' => 'N', 'role_code' => 'custom_night_shift'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $other = $this->createStaff(self::A, 'm@alpha.test', 'custom_other');
        $this->call(self::A, 'patch', "/api/v1/admin/staff/{$other['uuid']}", ['role_code' => 'custom_night_shift'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame('custom_night_shift', $this->json()['data']['role']['code']);

        $this->call(self::A, 'patch', '/api/v1/admin/roles/custom_night_shift', ['name' => 'Late Shift', 'description' => 'After 6 pm'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame(['Late Shift', 'After 6 pm', 2], [
            $this->json()['data']['name'], $this->json()['data']['description'], $this->json()['data']['staff_count'],
        ]);

        $this->call(self::A, 'delete', '/api/v1/admin/roles/custom_night_shift', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409, 'role in use');
        TestTenants::pdo(self::A)->exec("DELETE FROM staff_users WHERE email IN ('n@alpha.test', 'm@alpha.test')");
        $this->call(self::A, 'delete', '/api/v1/admin/roles/custom_night_shift', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame(0, $this->countRows(self::A, "SELECT COUNT(*) FROM roles WHERE code = 'custom_night_shift'"));

        $actions = array_column($this->rows(self::A, "SELECT action FROM audit_events WHERE action LIKE 'role.%' ORDER BY id"), 'action');
        $this->assertSame(['role.created', 'role.updated', 'role.deleted'], $actions);
    }

    public function testChangingPermissionsIsAudited(): void
    {
        $this->create('Packers', []);
        $this->call(self::A, 'patch', '/api/v1/admin/roles/custom_packers', ['permissions' => ['account.self']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame(['account.self'], $this->json()['data']['permissions']);
        $meta = json_decode((string)$this->rows(self::A, "SELECT metadata FROM audit_events WHERE action = 'role.updated'")[0]['metadata'], true);
        $this->assertSame(['permissions_added' => ['account.self'], 'permissions_removed' => []], $meta);
    }

    public function testValidation(): void
    {
        $this->create('Packers');
        foreach (
            [
                [['name' => '', 'permissions' => []], 'name'],
                [['name' => 'Packers', 'permissions' => []], 'name'],
                [['name' => 'Super Admin (Owner)', 'permissions' => []], 'name'],
                [['name' => 'X', 'permissions' => ['made.up']], 'permissions'],
                [['name' => 'X', 'permissions' => 'account.self'], 'permissions'],
            ] as [$body, $field]
        ) {
            $this->call(self::A, 'post', '/api/v1/admin/roles', $body, ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(422, (string)json_encode($body));
            $this->assertArrayHasKey($field, $this->json()['error']['details']['fields']);
        }
        $this->call(self::A, 'patch', '/api/v1/admin/roles/custom_nope', ['name' => 'Y'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
    }

    public function testReservedPermissionsStaySuperAdminOnly(): void
    {
        $this->create('Helpers');
        foreach (Permission::RESERVED as $reserved) {
            $this->call(self::A, 'post', '/api/v1/admin/roles', ['name' => 'Sneaky', 'permissions' => [$reserved]], ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(422, $reserved);
            $this->call(self::A, 'patch', '/api/v1/admin/roles/custom_helpers', ['permissions' => [$reserved]], ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(422, $reserved);
        }
        $this->assertSame(0, $this->countRows(self::A, "SELECT COUNT(*) FROM roles WHERE name = 'Sneaky'"));
    }

    public function testSuperAdminRoleIsLocked(): void
    {
        $this->call(self::A, 'patch', '/api/v1/admin/roles/super_admin', ['permissions' => ['account.self']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'patch', '/api/v1/admin/roles/super_admin', ['name' => 'Boss'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'delete', '/api/v1/admin/roles/super_admin', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
    }

    /**
     * Decision P3-D13: former built-in roles in existing stores.
     */
    public function testFormerBuiltInRolesAreRemovedOrConvertedOnMigration(): void
    {
        $pdo = TestTenants::pdo(self::A);
        $now = gmdate('Y-m-d H:i:s');
        foreach (['store_manager' => 'Store Manager', 'catalog_manager' => 'Catalog Manager'] as $code => $name) {
            $pdo->prepare("INSERT INTO roles (code, name, scope, is_system, sort_order, created, modified) VALUES (?, ?, 'store', 1, 10, ?, ?)")
                ->execute([$code, $name, $now, $now]);
            $pdo->prepare("INSERT INTO role_permissions (role_id, permission) VALUES (?, 'account.self')")
                ->execute([(int)$pdo->lastInsertId()]);
        }
        $this->createStaff(self::A, 'cat@alpha.test', 'catalog_manager');

        $this->migrate();
        $this->migrate();

        $this->assertSame(
            [['code' => 'catalog_manager', 'is_system' => 0], ['code' => 'super_admin', 'is_system' => 1]],
            array_map(
                fn(array $r) => ['code' => $r['code'], 'is_system' => (int)$r['is_system']],
                $this->rows(self::A, 'SELECT code, is_system FROM roles ORDER BY code'),
            ),
        );
        $this->assertSame('account.self', $this->rows(self::A, "SELECT rp.permission FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'catalog_manager'")[0]['permission']);

        // Now an ordinary role: the Super Admin can rename it and, once unused, delete it.
        $this->call(self::A, 'patch', '/api/v1/admin/roles/catalog_manager', ['name' => 'Catalog team'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $pdo->exec("DELETE FROM staff_users WHERE email = 'cat@alpha.test'");
        $this->call(self::A, 'delete', '/api/v1/admin/roles/catalog_manager', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
    }

    /**
     * Permissions are read per request, so a role change needs no sign-out. (Today only
     * account.self can be granted, and it is implicit; later phases' permissions make the
     * effect visible.)
     */
    public function testSignedInAdminsStaySignedInWhenTheirRoleChanges(): void
    {
        $this->createStaff(self::A, 'manager@alpha.test', 'custom_managers');
        $manager = $this->loginStaff(self::A, 'manager@alpha.test');
        $this->call(self::A, 'patch', '/api/v1/admin/roles/custom_managers', ['permissions' => []], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $manager]);
        $this->assertResponseCode(200, 'still signed in');
        $this->assertSame(['account.self'], $this->json()['data']['user']['permissions']);
    }

    public function testOtherRolesCannotManageRoles(): void
    {
        $this->createStaff(self::A, 'admin@alpha.test', 'custom_admins');
        $cookie = $this->loginStaff(self::A, 'admin@alpha.test');
        foreach (
            [
                ['get', '/api/v1/admin/roles', []], ['get', '/api/v1/admin/permissions', []],
                ['post', '/api/v1/admin/roles', ['name' => 'X', 'permissions' => []]],
                ['patch', '/api/v1/admin/roles/custom_admins', ['permissions' => []]],
                ['delete', '/api/v1/admin/roles/custom_admins', []],
            ] as [$method, $path, $body]
        ) {
            $this->call(self::A, $method, $path, $body, ['STAFFSESSID' => $cookie]);
            $this->assertResponseCode(403, "{$method} {$path}");
        }
    }
}
