<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Tenant DB table `menu_items` (Phase 06): menu items (tree, any depth). Used through the App\Cms services.
 */
class MenuItemsTable extends TenantAwareTable
{
    /**
     * @param array<string, mixed> $config Config.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('menu_items');
        $this->setPrimaryKey('id');
    }
}
