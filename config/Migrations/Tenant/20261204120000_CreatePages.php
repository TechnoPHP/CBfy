<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 06): CMS pages and their published versions.
 *
 * - `pages` holds each page's DRAFT (the builder saves here; the public storefront never reads it)
 *   plus its lifecycle (active / archived). `is_home` is 1 for the home page and NULL otherwise, so
 *   the unique index allows exactly one home page. The home page has no slug (it lives at /).
 * - `page_versions` is append-only: publish, rollback and unpublish each add a row. The storefront
 *   serves, per page, the version with the latest go_live_at that has passed (ties: the highest
 *   version_no), skipping cancelled ones (scheduling without a cron, P6-D7). content is a snapshot,
 *   so later draft edits never change what is live. Only cancelled_at/cancelled_by may be set
 *   later, and only on a scheduled version that hasn't gone live.
 */
class CreatePages extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('pages', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'CMS pages (draft + lifecycle)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('is_home', 'boolean', [
                'null' => true,
                'default' => null,
                'comment' => '1 = home page, else NULL',
            ])
            ->addColumn('status', 'string', [
                'limit' => 10,
                'null' => false,
                'default' => 'active',
                'comment' => 'active|archived',
            ])
            ->addColumn('archive_action', 'string', ['limit' => 10, 'null' => true, 'comment' => 'gone|redirect'])
            ->addColumn('archive_redirect', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('title', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('template', 'string', ['limit' => 40, 'null' => false, 'default' => 'default'])
            ->addColumn('seo_title', 'string', ['limit' => 70, 'null' => true])
            ->addColumn('seo_description', 'string', ['limit' => 320, 'null' => true])
            ->addColumn('noindex', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('featured_media_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('content', 'json', ['null' => false])
            ->addColumn('revision', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('updated_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_pages_uuid'])
            ->addIndex(['slug'], ['unique' => true, 'name' => 'uq_pages_slug'])
            ->addIndex(['is_home'], ['unique' => true, 'name' => 'uq_pages_home'])
            ->addIndex(['status', 'modified'], ['name' => 'ix_pages_status_modified'])
            ->create();

        $this->table('page_versions', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Published page versions (append-only)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('page_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('version_no', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('title', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('slug', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('template', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('seo_title', 'string', ['limit' => 70, 'null' => true])
            ->addColumn('seo_description', 'string', ['limit' => 320, 'null' => true])
            ->addColumn('noindex', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('featured_media_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('content', 'json', ['null' => true, 'comment' => 'NULL for an unpublish marker'])
            ->addColumn('go_live_at', 'datetime', ['null' => false])
            ->addColumn('source', 'string', ['limit' => 10, 'null' => false, 'comment' => 'publish|rollback|unpublish'])
            ->addColumn('rolled_back_from', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('note', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('published_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('published_at', 'datetime', ['null' => false])
            ->addColumn('cancelled_at', 'datetime', [
                'null' => true,
                'comment' => 'a scheduled version cancelled before going live',
            ])
            ->addColumn('cancelled_by', 'integer', ['signed' => false, 'null' => true])
            ->addIndex(['page_id', 'version_no'], ['unique' => true, 'name' => 'uq_page_versions_no'])
            ->addIndex(['page_id', 'go_live_at'], ['name' => 'ix_page_versions_live'])
            ->addForeignKey('page_id', 'pages', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_page_versions_page',
            ])
            ->create();
    }
}
