<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\ORM\TableRegistry;

/**
 * Builds the identity (array) of a signed-in account. Only ACTIVE accounts get an identity:
 * disabled, invited and unverified accounts are treated as signed out.
 *
 * Staff identity carries the role and its permissions (from role_permissions, which is synced
 * from RoleCatalog); account.self is always included.
 */
final class IdentityLoader
{
    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Account id.
     * @return array<string, mixed>|null
     */
    public function load(Realm $realm, int $userId): ?array
    {
        return $realm === Realm::Staff ? $this->staff($userId) : $this->customer($userId);
    }

    /**
     * @param int $id Staff user id.
     * @return array<string, mixed>|null
     */
    private function staff(int $id): ?array
    {
        $locator = TableRegistry::getTableLocator();
        $row = $locator->get('StaffUsers')->find()
            ->select([
                'StaffUsers.id', 'StaffUsers.uuid', 'StaffUsers.email', 'StaffUsers.name', 'StaffUsers.status',
                'StaffUsers.role_id', 'Roles.code', 'Roles.name',
            ])
            ->contain(['Roles'])
            ->where(['StaffUsers.id' => $id])
            ->disableHydration()
            ->first();
        if (!is_array($row) || $row['status'] !== 'active') {
            return null;
        }
        $permissions = $locator->get('RolePermissions')->find()
            ->select(['permission'])
            ->where(['role_id' => $row['role_id']])
            ->all()
            ->extract('permission')
            ->toList();
        $permissions = array_values(array_unique(array_merge(
            array_map('strval', $permissions),
            [Permission::ACCOUNT_SELF],
        )));
        sort($permissions);

        return [
            'id' => (int)$row['id'],
            'uuid' => (string)$row['uuid'],
            'email' => (string)$row['email'],
            'name' => (string)$row['name'],
            'realm' => Realm::Staff->value,
            'role' => ['code' => (string)$row['role']['code'], 'name' => (string)$row['role']['name']],
            'permissions' => $permissions,
        ];
    }

    /**
     * @param int $id Customer id.
     * @return array<string, mixed>|null
     */
    private function customer(int $id): ?array
    {
        $row = TableRegistry::getTableLocator()->get('Customers')->find()
            ->select(['id', 'uuid', 'email', 'first_name', 'last_name', 'status', 'email_verified_at'])
            ->where(['id' => $id])
            ->disableHydration()
            ->first();
        if (!is_array($row) || $row['status'] !== 'active') {
            return null;
        }

        return [
            'id' => (int)$row['id'],
            'uuid' => (string)$row['uuid'],
            'email' => (string)$row['email'],
            'first_name' => (string)$row['first_name'],
            'last_name' => (string)$row['last_name'],
            'realm' => Realm::Customer->value,
        ];
    }
}
