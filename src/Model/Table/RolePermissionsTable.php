<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `role_permissions` (Phase 03). Permission codes per role (written only by RoleCatalog::sync()).
 */
class RolePermissionsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('role_permissions');
        $this->setPrimaryKey(['role_id', 'permission']);
        $this->belongsTo('Roles', ['foreignKey' => 'role_id']);
    }
}
