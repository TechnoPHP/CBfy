<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 06, CR-03): storefront menus.
 *
 * - `menus.location` is header|footer (UNIQUE; NULL = not shown anywhere).
 * - `menu_items` is an adjacency tree with NO depth limit (parent_id, position). A `source` item
 *   (link_kind = source, source = categories) expands at render time into the product category tree
 *   (Phase 07 implements the category source).
 */
class CreateMenus extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('menus', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Storefront menus',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('location', 'string', ['limit' => 20, 'null' => true, 'comment' => 'header|footer'])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_menus_uuid'])
            ->addIndex(['location'], ['unique' => true, 'name' => 'uq_menus_location'])
            ->create();

        $this->table('menu_items', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Menu items (tree, any depth)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('menu_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('parent_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('position', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('label', 'string', ['limit' => 80, 'null' => false])
            ->addColumn('link_kind', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'page|home|stores|url|source',
            ])
            ->addColumn('source', 'string', ['limit' => 30, 'null' => true, 'comment' => 'categories'])
            ->addColumn('page_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('url', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('new_tab', 'boolean', ['null' => false, 'default' => false])
            ->addIndex(['menu_id', 'parent_id', 'position'], ['name' => 'ix_menu_items_tree'])
            ->addIndex(['page_id'], ['name' => 'ix_menu_items_page'])
            ->addForeignKey('menu_id', 'menus', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_menu_items_menu',
            ])
            ->addForeignKey('parent_id', 'menu_items', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_menu_items_parent',
            ])
            ->create();
    }
}
