<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Auth\RoleCatalog;
use App\Tenancy\Registry\TenantRecord;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\ConnectionManager;
use Migrations\Migrations;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Runs config/Migrations/Tenant against ONE tenant database with that tenant's MIGRATION
 * account (never the runtime account), through a temporary `tenant_migrator` connection
 * that is always removed afterwards.
 *
 * Used by `bin/cake tenant migrate` and the signed setup API
 * (POST /api/internal/v1/tenants/{uuid}/setup).
 */
final class TenantMigrator
{
    public const CONNECTION = 'tenant_migrator';
    public const SOURCE = 'Migrations/Tenant';

    /**
     * @param \App\Tenancy\CredentialCipher $cipher Cipher.
     */
    public function __construct(private readonly CredentialCipher $cipher)
    {
    }

    /**
     * @param \App\Tenancy\Registry\TenantRecord $record Tenant.
     * @return void
     * @throws \RuntimeException When migrations fail (message never contains credentials).
     */
    public function migrate(TenantRecord $record): void
    {
        $creds = TenantScope::migratorCredentials($record, $this->cipher);
        ConnectionManager::drop(self::CONNECTION);
        ConnectionManager::setConfig(self::CONNECTION, [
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
            'flags' => [PDO::ATTR_TIMEOUT => 5],
            'cacheMetadata' => false,
            'quoteIdentifiers' => false,
            'log' => false,
        ]);
        try {
            $ok = (new Migrations())->migrate(['connection' => self::CONNECTION, 'source' => self::SOURCE]);
            if (!$ok) {
                throw new RuntimeException('Tenant migrations reported failure.');
            }
            // Phase 03: system roles + permissions come from code; refresh them after every run.
            $connection = ConnectionManager::get(self::CONNECTION);
            assert($connection instanceof Connection);
            RoleCatalog::sync($connection);
        } finally {
            try {
                $conn = ConnectionManager::get(self::CONNECTION);
                if ($conn instanceof Connection) {
                    $conn->getDriver()->disconnect();
                }
            } catch (Throwable) {
                // Already gone.
            }
            ConnectionManager::drop(self::CONNECTION);
        }
    }
}
