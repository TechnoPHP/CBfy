<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `business_addresses` (Phase 04). Used through the App\Settings services.
 */
class BusinessAddressesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('business_addresses');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
