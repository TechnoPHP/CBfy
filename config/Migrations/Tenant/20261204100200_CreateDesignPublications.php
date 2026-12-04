<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 05): published design versions (history). Rows are never updated or deleted.
 *
 * The live design is the row with the highest version_no. tokens is a snapshot of the theme's
 * colors at publish time, so later edits to a theme never change the live store silently and a
 * rollback restores the exact old look.
 */
class CreateDesignPublications extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('design_publications', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Published storefront design versions',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('version_no', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('layout_code', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('layout_version', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('layout_settings', 'json', ['null' => false])
            ->addColumn('theme_source', 'string', ['limit' => 10, 'null' => false, 'comment' => 'platform|store'])
            ->addColumn('theme_ref', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('theme_name', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('tokens', 'json', ['null' => false])
            ->addColumn('source', 'string', ['limit' => 10, 'null' => false, 'comment' => 'publish|rollback'])
            ->addColumn('rolled_back_from', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('published_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('published_at', 'datetime', ['null' => false])
            ->addIndex(['version_no'], ['unique' => true, 'name' => 'uq_design_publications_version'])
            ->create();
    }
}
