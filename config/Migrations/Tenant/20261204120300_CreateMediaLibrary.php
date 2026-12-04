<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 06, P6-D3): the media library.
 *
 * - `storefront_assets` (Phase 05) becomes the library: kind `image` joins logo|favicon, plus
 *   alt text and a title. No second image table.
 * - `media_usages` records which page drafts and page versions use each image (kept up to date by
 *   the page service). Design usage is read from the design tables directly, as in Phase 05.
 */
class CreateMediaLibrary extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('storefront_assets')
            ->addColumn('alt_text', 'string', ['limit' => 255, 'null' => true, 'after' => 'original_name'])
            ->addColumn('title', 'string', ['limit' => 120, 'null' => true, 'after' => 'alt_text'])
            ->addIndex(['kind', 'id'], ['name' => 'ix_storefront_assets_kind'])
            ->update();

        $this->table('media_usages', [
            'id' => false,
            'primary_key' => ['media_id', 'owner_type', 'owner_id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Which page drafts / versions use which media',
        ])
            ->addColumn('media_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('owner_type', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'page_draft|page_version',
            ])
            ->addColumn('owner_id', 'integer', ['signed' => false, 'null' => false])
            ->addIndex(['owner_type', 'owner_id'], ['name' => 'ix_media_usages_owner'])
            ->create();
    }
}
