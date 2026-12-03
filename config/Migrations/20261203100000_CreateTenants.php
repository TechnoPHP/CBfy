<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Core DB: local copy of the tenant registry (pushed and signed by the Onboarding app,
 * docs/REGISTRY_CONTRACT.md). Platform metadata only, no tenant business data.
 *
 * - uuid: Onboarding tenants.uuid (same width as the source column).
 * - db_name: tnt_<websitename>[_N]; fixed at creation and never renamed.
 * - *_password_enc: libsodium secretbox, "<keyId>:<base64>" (App\Tenancy\CredentialCipher).
 * - registry_version: monotonic version from Onboarding; older pushes are ignored.
 */
class CreateTenants extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('tenants', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Tenant registry (local copy, pushed by Onboarding)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('uuid', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('display_name', 'string', ['limit' => 150, 'null' => true, 'default' => null])
            ->addColumn('status', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'provisioning|active|suspended|terminated|error',
            ])
            ->addColumn('db_name', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('db_host', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('db_port', 'smallinteger', ['signed' => false, 'null' => false, 'default' => 3306])
            ->addColumn('db_app_user', 'string', ['limit' => 32, 'null' => false, 'comment' => 'DML only'])
            ->addColumn('db_app_password_enc', 'text', ['null' => false])
            ->addColumn('db_migrator_user', 'string', ['limit' => 32, 'null' => false, 'comment' => 'DDL'])
            ->addColumn('db_migrator_password_enc', 'text', ['null' => false])
            ->addColumn('registry_version', 'biginteger', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('synced_at', 'datetime', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['uuid'], ['unique' => true, 'name' => 'uq_tenants_uuid'])
            ->addIndex(['db_name'], ['unique' => true, 'name' => 'uq_tenants_db_name'])
            ->addIndex(['status'], ['name' => 'ix_tenants_status'])
            ->create();
    }
}
