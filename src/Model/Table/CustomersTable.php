<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `customers` (Phase 03). Customer accounts (authentication core). Written through App\Service\Auth\CustomerAccountService.
 */
class CustomersTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('customers');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
