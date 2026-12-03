<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `staff_sessions` (Phase 03). Signed-in staff sessions. Used through App\Auth\Session\SessionStore.
 */
class StaffSessionsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('staff_sessions');
        $this->setPrimaryKey('id');
    }
}
