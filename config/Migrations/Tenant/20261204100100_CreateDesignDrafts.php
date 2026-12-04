<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 05): the store's working (draft) design. One row per store.
 *
 * layout_settings is keyed by layout code, so switching layouts keeps each layout's settings.
 * revision increases on every save; a save or publish with an older revision is refused (409).
 */
class CreateDesignDrafts extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('design_drafts', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Draft storefront design (one row)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('layout_code', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('layout_settings', 'json', ['null' => false])
            ->addColumn('theme_source', 'string', ['limit' => 10, 'null' => false, 'comment' => 'platform|store'])
            ->addColumn('theme_ref', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('tokens', 'json', ['null' => false])
            ->addColumn('revision', 'integer', ['signed' => false, 'null' => false, 'default' => 1])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->create();
    }
}
