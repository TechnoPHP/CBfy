<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `integration_configurations` (Phase 04). Used through the App\Settings services.
 */
class IntegrationConfigurationsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('integration_configurations');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
