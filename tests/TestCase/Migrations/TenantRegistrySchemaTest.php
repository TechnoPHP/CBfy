<?php
declare(strict_types=1);

namespace App\Test\TestCase\Migrations;

use Cake\Database\Connection;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * Schema of `tenants` and `tenant_domains` (config/Migrations, Phase 02).
 */
class TenantRegistrySchemaTest extends TestCase
{
    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $db = ConnectionManager::get('test');
        assert($db instanceof Connection);
        $this->db = $db;
    }

    private function insertTenant(string $uuid, string $dbName): int
    {
        $this->db->insert('tenants', [
            'uuid' => $uuid, 'status' => 'active', 'db_name' => $dbName, 'db_host' => 'h', 'db_port' => 3306,
            'db_app_user' => $dbName . '_app', 'db_app_password_enc' => 'v1:x',
            'db_migrator_user' => $dbName . '_mig', 'db_migrator_password_enc' => 'v1:y',
            'registry_version' => 1, 'synced_at' => '2026-12-03 00:00:00',
            'created' => '2026-12-03 00:00:00', 'modified' => '2026-12-03 00:00:00',
        ]);

        return (int)$this->db->getDriver()->lastInsertId();
    }

    private function insertDomain(int $tenantId, string $host): void
    {
        $this->db->insert('tenant_domains', [
            'tenant_id' => $tenantId, 'host' => $host, 'domain_type' => 'custom', 'is_primary' => 1, 'is_active' => 1,
            'created' => '2026-12-03 00:00:00', 'modified' => '2026-12-03 00:00:00',
        ]);
    }

    public function testConstraintsAndIndexes(): void
    {
        $tenants = $this->db->getSchemaCollection()->describe('tenants');
        $this->assertContains('uq_tenants_uuid', $tenants->constraints());
        $this->assertContains('uq_tenants_db_name', $tenants->constraints());
        $this->assertContains('ix_tenants_status', $tenants->indexes());

        $domains = $this->db->getSchemaCollection()->describe('tenant_domains');
        $this->assertContains('uq_tenant_domains_host', $domains->constraints());
        $this->assertContains('fk_tenant_domains_tenant_id', $domains->constraints());
    }

    public function testHostIsUniqueAcrossTenants(): void
    {
        $a = $this->insertTenant('a', 'tnt_a');
        $b = $this->insertTenant('b', 'tnt_b');
        $this->insertDomain($a, 'shop.example.com');

        $this->expectException(QueryException::class);
        $this->insertDomain($b, 'shop.example.com');
    }

    public function testDatabaseNameIsUnique(): void
    {
        $this->insertTenant('a', 'tnt_a');
        $this->expectException(QueryException::class);
        $this->insertTenant('b', 'tnt_a');
    }

    public function testTenantWithDomainsCannotBeDeleted(): void
    {
        $a = $this->insertTenant('a', 'tnt_a');
        $this->insertDomain($a, 'shop.example.com');
        $this->expectException(QueryException::class);
        $this->db->delete('tenants', ['id' => $a]);
    }
}
