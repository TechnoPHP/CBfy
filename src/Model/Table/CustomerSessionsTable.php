<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `customer_sessions` (Phase 03). Signed-in customer sessions. Used through App\Auth\Session\SessionStore.
 */
class CustomerSessionsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('customer_sessions');
        $this->setPrimaryKey('id');
    }
}
