<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `site_settings` (Phase 04). Used through the App\Settings services.
 */
class SiteSettingsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('site_settings');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
