<?php
declare(strict_types=1);

namespace App\Tenancy\Registry;

use App\Tenancy\Exception\RegistryUnavailableException;
use Cake\Core\Exception\CakeException;
use Cake\Database\Connection;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use PDOException;

/**
 * Reads the local tenant registry from the core DB (`tenants`, `tenant_domains`).
 *
 * Uses the runtime core connection (`default`, DML-only user). Database failures are
 * converted to RegistryUnavailableException; the original is kept as `previous` for
 * logs and contains no tenant credentials.
 */
final class DatabaseTenantRegistry implements TenantRegistryInterface
{
    private const SELECT = 'SELECT t.id, t.uuid, t.display_name, t.status, t.db_name, t.db_host, t.db_port,'
        . ' t.db_app_user, t.db_app_password_enc, t.db_migrator_user, t.db_migrator_password_enc,'
        . ' (SELECT p.host FROM tenant_domains p WHERE p.tenant_id = t.id AND p.is_primary = 1'
        . ' AND p.is_active = 1 ORDER BY p.id LIMIT 1) AS primary_host'
        . ' FROM tenants t';

    /**
     * @param string $connectionName Core connection name.
     */
    public function __construct(private readonly string $connectionName = 'default')
    {
    }

    /**
     * @inheritDoc
     */
    public function findByHost(string $host): ?TenantRecord
    {
        return $this->fetchOne(
            self::SELECT . ' INNER JOIN tenant_domains d ON d.tenant_id = t.id'
            . ' WHERE d.host = :host AND d.is_active = 1',
            ['host' => $host],
        );
    }

    /**
     * @inheritDoc
     */
    public function findByUuid(string $uuid): ?TenantRecord
    {
        return $this->fetchOne(self::SELECT . ' WHERE t.uuid = :uuid', ['uuid' => $uuid]);
    }

    /**
     * @param string $sql SQL with named placeholders.
     * @param array<string, string> $params Bound values.
     * @return \App\Tenancy\Registry\TenantRecord|null
     */
    private function fetchOne(string $sql, array $params): ?TenantRecord
    {
        try {
            $connection = ConnectionManager::get($this->connectionName);
            assert($connection instanceof Connection);
            $row = $connection->execute($sql, $params)->fetch('assoc');
        } catch (PDOException | DatabaseException | CakeException $e) {
            throw new RegistryUnavailableException('Tenant registry is unavailable.', 0, $e);
        }

        return is_array($row) ? TenantRecord::fromArray($row) : null;
    }
}
