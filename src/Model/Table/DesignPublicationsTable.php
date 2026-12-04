<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `design_publications` (Phase 05): published design versions (append-only). Used through the App\Storefront\Design services.
 */
class DesignPublicationsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('design_publications');
        $this->setPrimaryKey('id');
    }
}
