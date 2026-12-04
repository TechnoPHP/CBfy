<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `design_drafts` (Phase 05): the draft storefront design (one row). Used through the App\Storefront\Design services.
 */
class DesignDraftsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('design_drafts');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
