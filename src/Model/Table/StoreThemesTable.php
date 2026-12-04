<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `store_themes` (Phase 05): the store's own custom themes. Used through the App\Storefront\Design services.
 */
class StoreThemesTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('store_themes');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
