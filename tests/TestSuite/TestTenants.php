<?php
declare(strict_types=1);

namespace App\Test\TestSuite;

use App\Tenancy\Provisioning\DevTenantProvisioner;
use App\Tenancy\Registry\TenantRegistryWriter;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantDatabaseNamer;
use App\Tenancy\TenantMigrator;
use PDO;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Two REAL tenant databases for isolation tests: tnt_testalpha and tnt_testbeta, each with
 * its own DML-only and DDL accounts, created through the dev provisioner (once per test
 * process, fresh passwords every run).
 *
 * register() writes the tenants into the core TEST registry (tables are truncated between
 * tests by the Tenants/TenantDomains fixtures).
 *
 * Without TENANT_PROVISIONER_* the DB-backed tests are skipped locally, but FAIL when
 * REQUIRE_TENANT_DB_TESTS=1 (set in CI) so they can never be silently skipped there.
 */
final class TestTenants
{
    public const ALPHA = 'alpha';
    public const BETA = 'beta';

    /**
     * @var array<string, array{uuid: string, host: string, db: string, app_user: string, migrator_user: string,
     *   app_password: string, migrator_password: string}>
     */
    private static array $tenants = [];

    private static ?string $unavailableReason = null;

    /**
     * Ensures both databases exist (once per process) or skips/fails the current test.
     *
     * @return void
     */
    public static function requireDatabases(): void
    {
        if (self::$tenants === [] && self::$unavailableReason === null) {
            try {
                $provisioner = TenancyFactory::devProvisioner();
                foreach ([self::ALPHA, self::BETA] as $key) {
                    $db = 'tnt_test' . $key;
                    $users = TenantDatabaseNamer::userNames($db);
                    $passwords = $provisioner->provision($db, $users['app'], $users['migrator']);
                    self::$tenants[$key] = [
                        'uuid' => 'test-' . $key . '-0000-0000-000000000001',
                        'host' => $key . '.test.local',
                        'db' => $db,
                        'app_user' => $users['app'],
                        'migrator_user' => $users['migrator'],
                    ] + $passwords;
                }
            } catch (Throwable $e) {
                self::$unavailableReason = 'Tenant test databases unavailable: ' . $e->getMessage();
            }
        }
        if (self::$unavailableReason !== null) {
            if (getenv('REQUIRE_TENANT_DB_TESTS') === '1') {
                Assert::fail(self::$unavailableReason);
            }
            Assert::markTestSkipped(self::$unavailableReason);
        }
    }

    /**
     * @param string $key ALPHA or BETA.
     * @return array{uuid: string, host: string, db: string, app_user: string, migrator_user: string,
     *   app_password: string, migrator_password: string}
     */
    public static function get(string $key): array
    {
        self::requireDatabases();

        return self::$tenants[$key];
    }

    /**
     * Registers a test tenant in the core test registry.
     *
     * @param string $key ALPHA or BETA.
     * @param string $status Status.
     * @param int $version Registry version.
     * @param array<string, mixed> $databaseOverrides E.g. a wrong password.
     * @return array{uuid: string, host: string, db: string}
     */
    public static function register(
        string $key,
        string $status = 'active',
        int $version = 1,
        array $databaseOverrides = [],
    ): array {
        $t = self::get($key);
        self::writer()->apply($t['uuid'], [
            'registry_version' => $version,
            'display_name' => ucfirst($key) . ' Test Store',
            'status' => $status,
            'database' => $databaseOverrides + [
                'name' => $t['db'],
                'host' => (string)env('DB_HOST', '127.0.0.1'),
                'port' => (int)env('DB_PORT', '3306'),
                'app_user' => $t['app_user'],
                'app_password' => $t['app_password'],
                'migrator_user' => $t['migrator_user'],
                'migrator_password' => $t['migrator_password'],
            ],
            'domains' => [['host' => $t['host'], 'type' => 'platform_subdomain', 'primary' => true, 'active' => true]],
        ]);

        return ['uuid' => $t['uuid'], 'host' => $t['host'], 'db' => $t['db']];
    }

    /**
     * Drops every table of a test tenant database (with its migration account), so the next
     * tenant migration run builds the schema from scratch.
     *
     * @param string $key ALPHA or BETA.
     * @return void
     */
    public static function emptySchema(string $key): void
    {
        $pdo = self::pdo($key);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $pdo->query('SHOW TABLES');
        foreach ($tables !== false ? $tables->fetchAll(PDO::FETCH_COLUMN) : [] as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string)$table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Migrates a test tenant database (Phase 03+ schema) with its migration account.
     *
     * @param string $key ALPHA or BETA.
     * @return void
     */
    public static function migrate(string $key): void
    {
        $t = self::get($key);
        $record = TenancyFactory::registry()->findByUuid($t['uuid']);
        if ($record === null) {
            Assert::fail("Register test tenant {$key} before migrating it.");
        }
        (new TenantMigrator(TenancyFactory::cipher()))->migrate($record);
    }

    /**
     * Removes all auth/audit rows from a migrated test tenant (tests start from an empty store).
     *
     * @param string $key ALPHA or BETA.
     * @return void
     */
    public static function truncateAuthTables(string $key): void
    {
        $pdo = self::pdo($key);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (
            [
                'staff_sessions', 'staff_auth_tokens', 'staff_users',
                'customer_sessions', 'customer_auth_tokens', 'customers', 'audit_events',
                'site_settings', 'business_addresses', 'integration_configurations',
                'store_themes', 'design_drafts', 'design_publications', 'storefront_assets',
                'page_versions', 'pages', 'menu_items', 'menus', 'redirects', 'media_usages',
                'contact_messages', 'newsletter_subscribers',
            ] as $table
        ) {
            $pdo->exec("DELETE FROM `{$table}`");
        }
        // Addendum B: only Super Admin is built in; roles created by a test do not survive it.
        $pdo->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code <> 'super_admin'");
        $pdo->exec("DELETE FROM roles WHERE code <> 'super_admin'");
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * PDO on a test tenant database with its MIGRATION account (DDL + DML).
     *
     * @param string $key ALPHA or BETA.
     * @return \PDO
     */
    public static function pdo(string $key): PDO
    {
        $t = self::get($key);

        return new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s', env('DB_HOST', '127.0.0.1'), (int)env('DB_PORT', '3306'), $t['db']),
            $t['migrator_user'],
            $t['migrator_password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /**
     * @return \App\Tenancy\Registry\TenantRegistryWriter
     */
    public static function writer(): TenantRegistryWriter
    {
        return TenancyFactory::writer();
    }

    /**
     * Direct provisioner access (grant tests).
     *
     * @return \App\Tenancy\Provisioning\DevTenantProvisioner
     */
    public static function provisioner(): DevTenantProvisioner
    {
        return TenancyFactory::devProvisioner();
    }
}
