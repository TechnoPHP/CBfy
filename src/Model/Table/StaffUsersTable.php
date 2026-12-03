<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `staff_users` (Phase 03). Store admins. Written through App\Service\Auth\StaffAccountService.
 */
class StaffUsersTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('staff_users');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->belongsTo('Roles', ['foreignKey' => 'role_id', 'joinType' => 'INNER']);
    }
}
