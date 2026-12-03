<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `roles` (Phase 03). Store-admin roles (system roles synced from App\Auth\RoleCatalog).
 */
class RolesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('roles');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->hasMany('RolePermissions', ['foreignKey' => 'role_id', 'dependent' => false]);
    }
}
