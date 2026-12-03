<?php
declare(strict_types=1);

namespace App\Service\Auth;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\Permission;
use App\Auth\RoleCatalog;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Database\Connection;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Role management (Phase 03 Addenda A and B, decisions P3-D10…P3-D12). Used by the store's admin
 * API (Super Admin: roles.manage) AND the platform super admin's signed API, so every rule is here:
 *
 * - Super Admin (Owner) is the only built-in role and is locked: always every permission, never
 *   edited or deleted (P3-D12).
 * - Every other role is created by the Super Admin, who sets its name, description and permissions,
 *   renames it, and deletes it while no store admin has it.
 * - Reserved permissions (store admins, roles, audit) are never granted to another role (P3-D10).
 * - Changes apply on the next request of signed-in admins (permissions are read per request).
 * Every change is audited with the permissions added / removed.
 */
final class RoleService
{
    /**
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return list<array<string, mixed>> Super Admin first, then the store's roles by name.
     */
    public function list(): array
    {
        $roles = self::roles()->find()
            ->orderBy(['is_system' => 'DESC', 'sort_order' => 'ASC', 'name' => 'ASC'])
            ->disableHydration()
            ->all();
        $perms = [];
        foreach (TableRegistry::getTableLocator()->get('RolePermissions')->find()->disableHydration()->all() as $row) {
            $perms[(int)$row['role_id']][] = (string)$row['permission'];
        }
        $counts = [];
        $staff = TableRegistry::getTableLocator()->get('StaffUsers');
        $query = $staff->find();
        $rows = $query->select(['role_id', 'n' => $query->func()->count('*')])
            ->groupBy('role_id')
            ->disableHydration()
            ->all();
        foreach ($rows as $row) {
            $counts[(int)$row['role_id']] = (int)$row['n'];
        }
        $out = [];
        foreach ($roles as $role) {
            $id = (int)$role['id'];
            $list = $perms[$id] ?? [];
            sort($list);
            $out[] = [
                'code' => (string)$role['code'],
                'name' => (string)$role['name'],
                'description' => $role['description'],
                'is_system' => (bool)$role['is_system'],
                'is_locked' => $role['code'] === RoleCatalog::SUPER_ADMIN,
                'staff_count' => $counts[$id] ?? 0,
                'permissions' => $list,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{code: string, label: string, group: string, description: string, reserved: bool}>
     */
    public function permissions(): array
    {
        $out = [];
        foreach (Permission::catalog() as $code => $meta) {
            $out[] = ['code' => $code] + $meta + ['reserved' => Permission::isReserved($code)];
        }

        return $out;
    }

    /**
     * @param string $code Role code.
     * @return array<string, mixed>
     */
    public function find(string $code): array
    {
        foreach ($this->list() as $role) {
            if ($role['code'] === $code) {
                return $role;
            }
        }
        throw self::notFound();
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $data `name`, `description`, `permissions`.
     * @return array<string, mixed> The new role.
     */
    public function create(Actor $actor, array $data): array
    {
        $this->guard($actor);
        $name = self::name($data['name'] ?? null, null);
        $description = self::description($data['description'] ?? null);
        $permissions = self::permissionList($data['permissions'] ?? []);

        $table = self::roles();
        $code = $this->uniqueCode($name);
        $create = function (Connection $db) use ($table, $code, $name, $description, $permissions): EntityInterface {
            $role = $table->saveOrFail($table->newEntity([
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'scope' => 'store',
                'is_system' => false,
                'sort_order' => 1000,
            ], ['accessibleFields' => ['*' => true]]));
            RoleCatalog::replacePermissions($db, (int)$role->get('id'), $permissions);

            return $role;
        };
        $role = $table->getConnection()->transactional($create);
        $this->audit->record($actor, 'role.created', 'role', $code, ['name' => $name, 'permissions' => $permissions]);

        return $this->find((string)$role->get('code'));
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $code Role code.
     * @param array<string, mixed> $data `name?`, `description?`, `permissions?`.
     * @return array<string, mixed> The updated role.
     */
    public function update(Actor $actor, string $code, array $data): array
    {
        $this->guard($actor);
        $role = $this->entity($code);
        self::assertNotLocked($role);
        $changes = [];

        if (array_key_exists('name', $data) || array_key_exists('description', $data)) {
            if (array_key_exists('name', $data)) {
                $name = self::name($data['name'], (int)$role->get('id'));
                if ($name !== $role->get('name')) {
                    $changes['name'] = ['from' => $role->get('name'), 'to' => $name];
                    $role->set('name', $name);
                }
            }
            if (array_key_exists('description', $data)) {
                $role->set('description', self::description($data['description']));
            }
        }

        $before = $this->permissionsOf((int)$role->get('id'));
        $after = array_key_exists('permissions', $data) ? self::permissionList($data['permissions']) : $before;

        $table = self::roles();
        $table->getConnection()->transactional(function (Connection $db) use ($table, $role, $after): void {
            $role->set('modified', DateTime::now());
            $table->saveOrFail($role);
            RoleCatalog::replacePermissions($db, (int)$role->get('id'), $after);
        });

        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));
        if ($changes !== [] || $added !== [] || $removed !== [] || array_key_exists('description', $data)) {
            $this->audit->record($actor, 'role.updated', 'role', $code, $changes + [
                'permissions_added' => $added,
                'permissions_removed' => $removed,
            ]);
        }

        return $this->find($code);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $code Role code.
     * @return void
     */
    public function delete(Actor $actor, string $code): void
    {
        $this->guard($actor);
        $role = $this->entity($code);
        self::assertNotLocked($role);
        $inUse = TableRegistry::getTableLocator()->get('StaffUsers')->find()
            ->where(['role_id' => $role->get('id')])
            ->count();
        if ($inUse > 0) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                "This role is assigned to {$inUse} store admin(s). Give them another role first.",
                409,
            );
        }
        self::roles()->deleteOrFail($role);
        $this->audit->record($actor, 'role.deleted', 'role', $code, ['name' => $role->get('name')]);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @return void
     */
    private function guard(Actor $actor): void
    {
        if (!$actor->canManageRoles()) {
            throw new ApiException(ErrorCode::FORBIDDEN, 'Only a Super Admin can manage roles.', 403);
        }
    }

    /**
     * @param \Cake\Datasource\EntityInterface $role Role.
     * @return void
     */
    private static function assertNotLocked(EntityInterface $role): void
    {
        if ($role->get('code') === RoleCatalog::SUPER_ADMIN) {
            throw ApiException::validation([
                'role' => ['The Super Admin (Owner) role always has every permission and cannot be changed.'],
            ]);
        }
    }

    /**
     * @param mixed $value Input.
     * @param int|null $exceptId Role being renamed.
     * @return string
     */
    private static function name(mixed $value, ?int $exceptId): string
    {
        $name = is_string($value) ? trim($value) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            throw ApiException::validation(['name' => ['Enter a role name (up to 100 characters).']]);
        }
        $conditions = ['name' => $name];
        if ($exceptId !== null) {
            $conditions['id !='] = $exceptId;
        }
        if (self::roles()->exists($conditions)) {
            throw ApiException::validation(['name' => ['A role with this name already exists.']]);
        }

        return $name;
    }

    /**
     * @param mixed $value Input.
     * @return string|null
     */
    private static function description(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || mb_strlen(trim($value)) > 255) {
            throw ApiException::validation(['description' => ['Use up to 255 characters.']]);
        }

        return trim($value);
    }

    /**
     * Validated, sorted permission list for a role other than Super Admin.
     *
     * @param mixed $value Input.
     * @return list<string>
     */
    private static function permissionList(mixed $value): array
    {
        if (!is_array($value)) {
            throw ApiException::validation(['permissions' => ['Permissions must be a list.']]);
        }
        $known = Permission::all();
        $out = [];
        foreach ($value as $code) {
            if (!is_string($code) || !in_array($code, $known, true)) {
                $shown = is_string($code) ? $code : '?';
                throw ApiException::validation(['permissions' => ["Unknown permission: {$shown}."]]);
            }
            if (Permission::isReserved($code)) {
                throw ApiException::validation([
                    'permissions' => ["\"{$code}\" can only belong to the Super Admin role."],
                ]);
            }
            $out[] = $code;
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /**
     * @param string $name Role name.
     * @return string
     */
    private function uniqueCode(string $name): string
    {
        $slug = strtolower(trim((string)preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_'));
        $base = 'custom_' . substr($slug === '' ? 'role' : $slug, 0, 36);
        $code = $base;
        $n = 2;
        while (self::roles()->exists(['code' => $code])) {
            $code = $base . '_' . $n++;
        }

        return $code;
    }

    /**
     * @param int $roleId Role id.
     * @return list<string> Sorted permissions.
     */
    private function permissionsOf(int $roleId): array
    {
        $list = TableRegistry::getTableLocator()->get('RolePermissions')->find()
            ->select(['permission'])
            ->where(['role_id' => $roleId])
            ->all()
            ->extract('permission')
            ->toList();
        $list = array_map('strval', $list);
        sort($list);

        return $list;
    }

    /**
     * @param string $code Code.
     * @return \Cake\Datasource\EntityInterface
     */
    private function entity(string $code): EntityInterface
    {
        $role = self::roles()->find()->where(['code' => $code])->first();
        if (!$role instanceof EntityInterface) {
            throw self::notFound();
        }

        return $role;
    }

    /**
     * @return \App\Error\ApiException
     */
    private static function notFound(): ApiException
    {
        return new ApiException(ErrorCode::NOT_FOUND, 'Role not found.', 404);
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function roles(): Table
    {
        return TableRegistry::getTableLocator()->get('Roles');
    }
}
