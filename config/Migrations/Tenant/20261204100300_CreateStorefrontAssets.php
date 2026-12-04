<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 05): images uploaded for the storefront design (logo, favicon).
 *
 * path is RELATIVE to the store's folder (<store uuid>/), e.g. storefront/assets/<random>.png,
 * so a store cloned from a template store by Onboarding (database + folder copy) stays valid.
 */
class CreateStorefrontAssets extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('storefront_assets', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Storefront design images (logo, favicon)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('kind', 'string', ['limit' => 20, 'null' => false, 'comment' => 'logo|favicon'])
            ->addColumn('path', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('content_type', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('bytes', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('width', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('height', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('sha256', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('original_name', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('uploaded_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['path'], ['unique' => true, 'name' => 'uq_storefront_assets_path'])
            ->create();
    }
}
