<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `page_versions` (Phase 06): published page versions (append-only). Used through the App\Cms services.
 */
class PageVersionsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('page_versions');
        $this->setPrimaryKey('id');
    }
}
