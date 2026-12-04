<?php
declare(strict_types=1);

namespace App\Test\TestCase\Migrations;

use App\Auth\Permission;
use App\Tenancy\TenantMigrator;
use App\Test\TestSuite\TestTenants;
use Cake\Cache\Cache;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use Migrations\Migrations;
use PDO;

/**
 * Tenant migrations (Phases 03–05) are reversible: migrate -> rollback (all) -> migrate on a real
 * tenant database, and the roles are synced from code afterwards.
 */
class TenantAuthSchemaTest extends TestCase
{
    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    private const TABLES = [
        'audit_events', 'business_addresses', 'contact_messages', 'customer_auth_tokens', 'customer_sessions',
        'customers', 'design_drafts', 'design_publications', 'integration_configurations', 'media_usages',
        'menu_items', 'menus', 'newsletter_subscribers', 'page_versions', 'pages', 'redirects', 'role_permissions',
        'roles', 'site_settings', 'staff_auth_tokens', 'staff_sessions', 'staff_users', 'store_themes',
        'storefront_assets',
    ];

    protected function tearDown(): void
    {
        ConnectionManager::drop('tenant_schema_test');
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function tables(PDO $pdo): array
    {
        $stmt = $pdo->query('SHOW TABLES');
        $all = $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_intersect(self::TABLES, array_map('strval', $all)));
    }

    public function testMigrateRollbackMigrate(): void
    {
        TestTenants::requireDatabases();
        Cache::clear('tenant_registry');
        TestTenants::register(TestTenants::BETA);
        TestTenants::migrate(TestTenants::BETA);
        $pdo = TestTenants::pdo(TestTenants::BETA);
        $this->assertSame(self::TABLES, $this->tables($pdo));

        $t = TestTenants::get(TestTenants::BETA);
        ConnectionManager::setConfig('tenant_schema_test', [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'host' => (string)env('DB_HOST', '127.0.0.1'),
            'port' => (string)env('DB_PORT', '3306'),
            'database' => $t['db'],
            'username' => $t['migrator_user'],
            'password' => $t['migrator_password'],
            'cacheMetadata' => false,
        ]);
        $migrations = new Migrations();
        $this->assertTrue($migrations->rollback([
            'connection' => 'tenant_schema_test',
            'source' => TenantMigrator::SOURCE,
            'target' => '0',
        ]));
        $this->assertSame([], $this->tables($pdo));

        TestTenants::migrate(TestTenants::BETA);
        $this->assertSame(self::TABLES, $this->tables($pdo));
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn(), 'only Super Admin is built in');
        $this->assertSame(
            (function (): array {
                $all = Permission::all();
                sort($all);

                return $all;
            })(),
            $pdo->query(
                "SELECT rp.permission FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'super_admin' ORDER BY 1",
            )->fetchAll(PDO::FETCH_COLUMN),
        );

        // Idempotent role sync.
        TestTenants::migrate(TestTenants::BETA);
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn());
        $this->assertSame(count(Permission::all()), (int)$pdo->query('SELECT COUNT(*) FROM role_permissions')->fetchColumn());
    }
}
