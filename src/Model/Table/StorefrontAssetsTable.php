<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `storefront_assets` (Phase 05): storefront logo/favicon images. Used through the App\Storefront\Design services.
 */
class StorefrontAssetsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('storefront_assets');
        $this->setPrimaryKey('id');
    }
}
