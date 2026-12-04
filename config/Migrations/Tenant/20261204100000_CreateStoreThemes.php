<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 05): the store's own custom themes (decision P5-D6).
 *
 * A theme is a color combination with fonts (validated tokens, see docs/STOREFRONT_DESIGN.md).
 * base_theme_code remembers the platform theme it was copied from, so a layout that limits its
 * themes can decide whether this custom theme suits it.
 */
class CreateStoreThemes extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('store_themes', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Store custom themes (color combinations)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'uuid', ['null' => false])
            ->addColumn('name', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('base_theme_code', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('tokens', 'json', ['null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_store_themes_uuid'])
            ->addIndex(['name'], ['unique' => true, 'name' => 'uq_store_themes_name'])
            ->create();
    }
}
