<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Tenant DB (Phase 04): one row per configured integration (smtp, storage, google_maps, …).
 *
 * - settings: validated NON-secret configuration (JSON).
 * - secrets_enc: secrets encrypted with TENANT_SETTINGS_KEY (XChaCha20-Poly1305, bound to the
 *   store uuid and integration code; decision P4-D1). Never returned to the browser.
 * - secret_fields: names of the secrets that are set (e.g. ["password"]), never values.
 * Integration definitions live in code (App\Settings\IntegrationCatalog).
 */
class CreateIntegrationConfigurations extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('integration_configurations', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Store integrations (secrets encrypted)',
        ])
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('integration_code', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('enabled', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('environment', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('status', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'not_configured|configured|error',
            ])
            ->addColumn('settings', 'json', ['null' => true])
            ->addColumn('secrets_enc', 'text', ['null' => true])
            ->addColumn('secret_fields', 'json', ['null' => true])
            ->addColumn('last_tested_at', 'datetime', ['null' => true])
            ->addColumn('last_test_status', 'string', ['limit' => 10, 'null' => true, 'comment' => 'ok|failed'])
            ->addColumn('last_test_message', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['integration_code'], ['unique' => true, 'name' => 'uq_integration_configurations_code'])
            ->create();
    }
}
