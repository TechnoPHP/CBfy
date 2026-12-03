<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\Database\Connection;
use LogicException;

/**
 * The only built-in store-admin role: Super Admin (Owner) (Phase 03 Addendum B, decision P3-D12).
 *
 * Every other role is created by the store's Super Admin (or the platform super admin), who
 * chooses its permissions and assigns it to store admins (App\Service\Auth\RoleService).
 *
 * sync() runs after every tenant migration (TenantMigrator):
 * - upserts Super Admin and gives it every permission (it is locked);
 * - P3-D13: removes former built-in roles (Phase 03 before Addendum B) that no admin has, and turns
 *   the ones still assigned into ordinary store roles (same name and permissions);
 * - removes unknown and reserved permission codes from every other role (P3-D5 / P3-D10).
 */
final class RoleCatalog
{
    public const SUPER_ADMIN = 'super_admin';

    /**
     * @return array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public static function definitions(): array
    {
        $roles = [
            self::SUPER_ADMIN => [
                'name' => 'Super Admin (Owner)',
                'description' => 'Store owner. Has every permission; the only role that can manage store admins,'
                    . ' roles and the audit log.',
                'permissions' => Permission::all(),
            ],
        ];
        self::assertValid($roles);

        return $roles;
    }

    /**
     * @param array<string, array{name: string, description: string, permissions: list<string>}> $roles Roles.
     * @return void
     * @throws \LogicException When a reserved permission is granted to a role other than SUPER_ADMIN.
     */
    public static function assertValid(array $roles): void
    {
        $known = Permission::all();
        foreach ($roles as $code => $role) {
            foreach ($role['permissions'] as $permission) {
                if (!in_array($permission, $known, true)) {
                    throw new LogicException("Role {$code} has unknown permission {$permission}.");
                }
                if ($code !== self::SUPER_ADMIN && Permission::isReserved($permission)) {
                    throw new LogicException(
                        "Permission {$permission} is reserved for the Super Admin role and cannot be granted to"
                        . " {$code}.",
                    );
                }
            }
        }
    }

    /**
     * Idempotent. See the class doc.
     *
     * @param \Cake\Database\Connection $db Tenant connection (needs DML).
     * @return void
     */
    public static function sync(Connection $db): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $db->transactional(function (Connection $db) use ($now): void {
            $owner = self::definitions()[self::SUPER_ADMIN];
            $row = $db->execute('SELECT id FROM roles WHERE code = :code', ['code' => self::SUPER_ADMIN])
                ->fetch('assoc');
            if (is_array($row)) {
                $ownerId = (int)$row['id'];
                $db->update('roles', [
                    'name' => $owner['name'],
                    'description' => $owner['description'],
                    'scope' => 'store',
                    'is_system' => true,
                    'sort_order' => 0,
                    'modified' => $now,
                ], ['id' => $ownerId], ['is_system' => 'boolean']);
            } else {
                $db->insert('roles', [
                    'code' => self::SUPER_ADMIN,
                    'name' => $owner['name'],
                    'description' => $owner['description'],
                    'scope' => 'store',
                    'is_system' => true,
                    'sort_order' => 0,
                    'created' => $now,
                    'modified' => $now,
                ], ['is_system' => 'boolean']);
                $ownerId = (int)$db->getDriver()->lastInsertId();
            }
            self::replacePermissions($db, $ownerId, $owner['permissions']);

            // P3-D13: former built-in roles. Unused -> removed; assigned -> ordinary store role.
            $former = $db->execute(
                'SELECT r.id, (SELECT COUNT(*) FROM staff_users s WHERE s.role_id = r.id) AS used'
                . ' FROM roles r WHERE r.is_system = 1 AND r.id <> :owner',
                ['owner' => $ownerId],
            )->fetchAll('assoc');
            foreach ($former as $role) {
                if ((int)$role['used'] === 0) {
                    $db->delete('roles', ['id' => (int)$role['id']]);
                } else {
                    $db->update(
                        'roles',
                        ['is_system' => false, 'sort_order' => 1000, 'modified' => $now],
                        ['id' => (int)$role['id']],
                        ['is_system' => 'boolean'],
                    );
                }
            }

            // Every other role: drop unknown and reserved codes (P3-D5 / P3-D10).
            $allowed = array_values(array_filter(Permission::all(), fn(string $p) => !Permission::isReserved($p)));
            $db->delete('role_permissions', [
                'role_id !=' => $ownerId,
                'permission NOT IN' => $allowed,
            ]);
        });
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param int $roleId Role id.
     * @param list<string> $permissions Permissions.
     * @return void
     */
    public static function replacePermissions(Connection $db, int $roleId, array $permissions): void
    {
        $db->delete('role_permissions', ['role_id' => $roleId]);
        foreach (array_values(array_unique($permissions)) as $permission) {
            $db->insert('role_permissions', ['role_id' => $roleId, 'permission' => $permission]);
        }
    }
}
