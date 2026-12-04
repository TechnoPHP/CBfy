<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `menus` (Phase 06): storefront menus. Used through the App\Cms services.
 */
class MenusTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('menus');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
    }
}
