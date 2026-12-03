<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Exception\TenantRequiredException;
use App\Tenancy\Exception\TenantUnavailableException;
use Cake\Core\Configure;
use Cake\Core\Exception\CakeException;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\FactoryLocator;
use Cake\Log\Log;
use Closure;
use LogicException;
use PDO;
use PDOException;
use Throwable;

/**
 * Owns the per-request/per-job tenant database connection, registered in Cake's
 * ConnectionManager as `tenant` (TenantAwareTable uses it).
 *
 * - activate(): remembers the tenant and HOW to get its credentials. Nothing is decrypted
 *   and no network connection is made, so requests that never touch the tenant DB cost nothing.
 * - connection(): on first use decrypts, connects with the tenant's DML-only user and verifies
 *   `SELECT DATABASE()` equals the expected name before returning the connection.
 * - release(): disconnects, removes the `tenant` config and clears the Table registry, so no
 *   connection or Table object bound to one tenant survives into the next request/job.
 *   Always called in `finally` by TenantResolutionMiddleware and TenantScope.
 *
 * State is static because Cake's ConnectionManager is a static registry (risk A4).
 */
final class TenantConnectionManager
{
    public const CONNECTION = 'tenant';

    private static ?TenantContext $context = null;

    /**
     * @var (\Closure(): \App\Tenancy\TenantDbCredentials)|null
     */
    private static ?Closure $credentials = null;

    private static bool $verified = false;

    /**
     * @param \App\Tenancy\TenantContext $context Tenant.
     * @param \Closure(): \App\Tenancy\TenantDbCredentials $credentials Lazy credential loader.
     * @return void
     * @throws \LogicException When another tenant is active (would leak).
     */
    public static function activate(TenantContext $context, Closure $credentials): void
    {
        if (self::$context !== null) {
            throw new LogicException('A tenant connection is already active; release it first.');
        }
        self::$context = $context;
        self::$credentials = $credentials;
        self::$verified = false;
    }

    /**
     * @return bool
     */
    public static function isActive(): bool
    {
        return self::$context !== null;
    }

    /**
     * True once a real connection has been opened for the active tenant.
     *
     * @return bool
     */
    public static function isConnected(): bool
    {
        return self::$verified;
    }

    /**
     * The verified connection to the active tenant's database.
     *
     * @return \Cake\Database\Connection
     * @throws \App\Tenancy\Exception\TenantRequiredException When no tenant is active.
     * @throws \App\Tenancy\Exception\TenantUnavailableException When the DB is unreachable or wrong.
     */
    public static function connection(): Connection
    {
        $context = self::$context ?? throw new TenantRequiredException();
        $loader = self::$credentials;
        assert($loader instanceof Closure);

        if (!in_array(self::CONNECTION, ConnectionManager::configured(), true)) {
            ConnectionManager::setConfig(self::CONNECTION, self::config($loader()));
        }
        $connection = ConnectionManager::get(self::CONNECTION);
        assert($connection instanceof Connection);

        if (!self::$verified) {
            try {
                $row = $connection->execute('SELECT DATABASE() AS db')->fetch('assoc');
            } catch (PDOException | DatabaseException | CakeException $e) {
                self::dropConnection();
                Log::warning('Tenant database connection failed', [
                    'tenant_uuid' => $context->uuid,
                    'error_code' => $e->getCode(),
                ]);
                throw new TenantUnavailableException();
            }
            $actual = is_array($row) ? ($row['db'] ?? null) : null;
            if ($actual !== $context->dbName) {
                self::dropConnection();
                Log::critical('Tenant connection reached an unexpected database; refusing to use it', [
                    'tenant_uuid' => $context->uuid,
                ]);
                throw new TenantUnavailableException();
            }
            self::$verified = true;
        }

        return $connection;
    }

    /**
     * Disconnects and forgets the active tenant. Safe to call when nothing is active.
     *
     * @return void
     */
    public static function release(): void
    {
        $wasActive = self::$context !== null;
        self::dropConnection();
        self::$context = null;
        self::$credentials = null;
        self::$verified = false;
        if ($wasActive) {
            // Table instances cache their Connection object; never let one cross tenants.
            FactoryLocator::get('Table')->clear();
        }
    }

    /**
     * @return void
     */
    private static function dropConnection(): void
    {
        if (!in_array(self::CONNECTION, ConnectionManager::configured(), true)) {
            return;
        }
        try {
            $connection = ConnectionManager::get(self::CONNECTION);
            if ($connection instanceof Connection) {
                $connection->getDriver()->disconnect();
            }
        } catch (Throwable) {
            // Nothing to disconnect.
        }
        ConnectionManager::drop(self::CONNECTION);
        self::$verified = false;
    }

    /**
     * @param \App\Tenancy\TenantDbCredentials $creds Credentials.
     * @return array<string, mixed>
     */
    private static function config(TenantDbCredentials $creds): array
    {
        return [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'host' => $creds->host,
            'port' => (string)$creds->port,
            'database' => $creds->database,
            'username' => $creds->username,
            'password' => $creds->password,
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [PDO::ATTR_TIMEOUT => (int)Configure::read('Tenancy.connectTimeout', 3)],
            // Schema metadata is cached per connection NAME; all tenants share the name
            // "tenant", so caching could mix schemas during a rolling tenant migration.
            'cacheMetadata' => false,
            'quoteIdentifiers' => false,
            'log' => false,
        ];
    }
}
