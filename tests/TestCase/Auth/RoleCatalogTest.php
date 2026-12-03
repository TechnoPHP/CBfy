<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Auth\Permission;
use App\Auth\RoleCatalog;
use Cake\TestSuite\TestCase;
use LogicException;

/**
 * Role catalog (Super Admin only, decision P3-D12) and the reserved store-admin permissions (P3-D5).
 */
class RoleCatalogTest extends TestCase
{
    public function testSuperAdminIsTheOnlyBuiltInRole(): void
    {
        // Addendum B (decision P3-D12): every other role is created by the store's Super Admin.
        $roles = RoleCatalog::definitions();
        $this->assertSame([RoleCatalog::SUPER_ADMIN], array_keys($roles));
        $this->assertSame('Super Admin (Owner)', $roles[RoleCatalog::SUPER_ADMIN]['name']);
        $this->assertSame(Permission::all(), $roles[RoleCatalog::SUPER_ADMIN]['permissions']);
    }

    public function testOnlySuperAdminHoldsReservedPermissions(): void
    {
        foreach (RoleCatalog::definitions() as $code => $role) {
            $reserved = array_intersect($role['permissions'], Permission::RESERVED);
            if ($code === RoleCatalog::SUPER_ADMIN) {
                $this->assertEqualsCanonicalizing(Permission::RESERVED, array_values($reserved));
            } else {
                $this->assertSame([], array_values($reserved), "{$code} must not hold reserved permissions");
            }
            $this->assertContains(Permission::ACCOUNT_SELF, $role['permissions'], $code);
        }
    }

    public function testCatalogRefusesReservedPermissionForOtherRoles(): void
    {
        foreach (Permission::RESERVED as $permission) {
            try {
                RoleCatalog::assertValid([
                    'custom_helpers' => ['name' => 'x', 'description' => 'x', 'permissions' => [$permission]],
                ]);
                $this->fail("{$permission} was granted to a non-Super Admin role");
            } catch (LogicException $e) {
                $this->assertStringContainsString('reserved', $e->getMessage());
            }
        }
    }

    public function testCatalogRefusesUnknownPermissions(): void
    {
        $this->expectException(LogicException::class);
        RoleCatalog::assertValid(['x' => ['name' => 'x', 'description' => 'x', 'permissions' => ['made.up']]]);
    }
}
