<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 04): non-secret store settings (profile, regional, storefront status).
 *
 * Allowed groups/keys, types, defaults and validation are defined in code
 * (App\Settings\SettingsCatalog); unknown keys are never stored. Secrets never go here.
 */
class CreateSiteSettings extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('site_settings', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Non-secret store settings (catalog in code)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('setting_group', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('setting_key', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('setting_value', 'json', ['null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['setting_group', 'setting_key'], ['unique' => true, 'name' => 'uq_site_settings_group_key'])
            ->create();
    }
}
