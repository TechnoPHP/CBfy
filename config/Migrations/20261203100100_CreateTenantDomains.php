<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Core DB: hosts that resolve to a tenant.
 *
 * host is UNIQUE across ALL tenants (normalised: lowercase, punycode, no port, no trailing
 * dot), so one host can never resolve to two stores. Inactive rows behave like unknown hosts.
 */
class CreateTenantDomains extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Change.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('tenant_domains', [
            'id' => false,
            'primary_key' => ['id'],
            'collation' => 'utf8mb4_0900_ai_ci',
            'comment' => 'Host -> tenant mapping (host globally unique)',
        ])
            ->addColumn('id', 'biginteger', ['identity' => true, 'signed' => false, 'null' => false])
            ->addColumn('tenant_id', 'biginteger', ['signed' => false, 'null' => false])
            ->addColumn('host', 'string', ['limit' => 253, 'null' => false])
            ->addColumn('domain_type', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'platform_subdomain|custom',
            ])
            ->addColumn('is_primary', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('is_active', 'boolean', ['null' => false, 'default' => true])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['host'], ['unique' => true, 'name' => 'uq_tenant_domains_host'])
            ->addIndex(['tenant_id'], ['name' => 'ix_tenant_domains_tenant_id'])
            ->addForeignKey('tenant_id', 'tenants', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'RESTRICT',
                'constraint' => 'fk_tenant_domains_tenant_id',
            ])
            ->create();
    }
}
