<?php
declare(strict_types=1);

namespace App\Tenancy\Registry;

use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Tenancy\CredentialCipher;
use App\Tenancy\HostNormalizer;
use App\Tenancy\TenantDatabaseNamer;
use App\Tenancy\TenantStatus;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use PDOException;

/**
 * Applies a tenant state push from the Onboarding app to the local registry
 * (docs/REGISTRY_CONTRACT.md). Also used by `bin/cake tenant provision-dev`.
 *
 * - Validates everything; never trusts the payload.
 * - Idempotent and ordered by `registry_version`: an equal or older version is ignored.
 * - `db_name` is immutable once registered (409 if a push tries to change it).
 * - A host owned by another tenant is refused (409), so a host can never map to two stores.
 * - Passwords are encrypted before they are written; responses never contain them.
 * - One transaction; cache entries for every old and new host are invalidated after commit.
 */
final class TenantRegistryWriter
{
    public const RESULT_APPLIED = 'applied';
    public const RESULT_IGNORED_STALE = 'ignored_stale';
    public const DOMAIN_TYPES = ['platform_subdomain', 'custom'];
    public const MAX_DOMAINS = 50;
    public const UUID_PATTERN = '/^[A-Za-z0-9-]{1,50}$/';

    /**
     * @param \App\Tenancy\CredentialCipher $cipher Cipher.
     * @param \App\Tenancy\Registry\CachedTenantRegistry|null $cache Cache to invalidate.
     * @param list<string> $platformHosts Hosts that may never be assigned to a tenant.
     * @param string $connectionName Core connection.
     */
    public function __construct(
        private readonly CredentialCipher $cipher,
        private readonly ?CachedTenantRegistry $cache,
        private readonly array $platformHosts,
        private readonly string $connectionName = 'default',
    ) {
    }

    /**
     * @param string $uuid Tenant uuid (from the URL).
     * @param array<string, mixed> $payload Decoded JSON body.
     * @return array{result: string, registry_version: int}
     */
    public function apply(string $uuid, array $payload): array
    {
        if (!preg_match(self::UUID_PATTERN, $uuid)) {
            throw ApiException::validation(['uuid' => ['format' => 'Invalid tenant uuid.']]);
        }

        $db = ConnectionManager::get($this->connectionName);
        assert($db instanceof Connection);

        $invalidateHosts = [];
        try {
            $result = $db->transactional(function (Connection $db) use ($uuid, $payload, &$invalidateHosts): array {
                $existing = $db->execute(
                    'SELECT id, db_name, db_app_user, db_migrator_user, registry_version'
                    . ' FROM tenants WHERE uuid = :uuid FOR UPDATE',
                    ['uuid' => $uuid],
                )->fetch('assoc');
                $existing = is_array($existing) ? $existing : null;

                $data = $this->validate($payload, $existing);

                if ($existing !== null && $data['registry_version'] <= (int)$existing['registry_version']) {
                    return [
                        'result' => self::RESULT_IGNORED_STALE,
                        'registry_version' => (int)$existing['registry_version'],
                    ];
                }

                $hosts = array_column($data['domains'], 'host');
                $this->assertHostsFree($db, $hosts, $existing !== null ? (int)$existing['id'] : null);

                $now = gmdate('Y-m-d H:i:s');
                if ($existing === null) {
                    $this->assertDbNameFree($db, $data['database']['name']);
                    $tenantId = $this->insertTenant($db, $uuid, $data, $now);
                } else {
                    $tenantId = (int)$existing['id'];
                    $this->updateTenant($db, $tenantId, $data, $now);
                }

                $oldHosts = $db->execute(
                    'SELECT host FROM tenant_domains WHERE tenant_id = :id',
                    ['id' => $tenantId],
                )->fetchAll('assoc');
                $invalidateHosts = array_values(array_unique(array_merge(
                    array_map(static fn(array $r): string => (string)$r['host'], $oldHosts),
                    $hosts,
                )));
                $this->replaceDomains($db, $tenantId, $data['domains'], $now);

                return ['result' => self::RESULT_APPLIED, 'registry_version' => $data['registry_version']];
            });
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                // Lost a race on a unique key (host or db_name).
                throw new ApiException(
                    ErrorCode::CONFLICT,
                    'A host or database name is already registered to another tenant.',
                    409,
                );
            }
            throw $e;
        }

        if ($result['result'] === self::RESULT_APPLIED) {
            $this->cache?->invalidate($invalidateHosts, [$uuid]);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $p Payload.
     * @param array<string, mixed>|null $existing Existing row.
     * @return array{registry_version: int, display_name: string|null, status: string,
     *   database: array<string, mixed>, domains: list<array{host: string, type: string, primary: bool, active: bool}>}
     */
    private function validate(array $p, ?array $existing): array
    {
        $errors = [];

        $version = $p['registry_version'] ?? null;
        if (!is_int($version) || $version < 1) {
            $errors['registry_version'] = ['type' => 'Must be a positive integer.'];
        }

        $displayName = $p['display_name'] ?? null;
        if ($displayName !== null && (!is_string($displayName) || mb_strlen($displayName) > 150)) {
            $errors['display_name'] = ['length' => 'Must be a string of at most 150 characters.'];
        }

        $status = $p['status'] ?? null;
        if (!is_string($status) || TenantStatus::tryFrom($status) === null) {
            $errors['status'] = ['inList' => 'Must be one of: ' . implode(', ', TenantStatus::values()) . '.'];
        }

        $database = $this->validateDatabase($p['database'] ?? null, $existing, $errors);
        $domains = $this->validateDomains($p['domains'] ?? null, $errors);

        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        assert(is_int($version) && is_string($status));

        if (
            $existing !== null && isset($database['name'])
            && $database['name'] !== $existing['db_name']
        ) {
            throw new ApiException(ErrorCode::CONFLICT, 'The database name of a tenant cannot change.', 409);
        }

        return [
            'registry_version' => $version,
            'display_name' => is_string($displayName) ? $displayName : null,
            'status' => $status,
            'database' => $database,
            'domains' => $domains,
        ];
    }

    /**
     * @param mixed $db `database` value.
     * @param array<string, mixed>|null $existing Existing row.
     * @param array<string, mixed> $errors Errors (by reference).
     * @return array<string, mixed>
     */
    private function validateDatabase(mixed $db, ?array $existing, array &$errors): array
    {
        if ($db === null && $existing !== null) {
            return [];
        }
        if (!is_array($db)) {
            $errors['database'] = ['_required' => 'Database details are required for a new tenant.'];

            return [];
        }

        $isNew = $existing === null;
        $out = [];
        $fieldErrors = [];

        $name = $db['name'] ?? null;
        if ($name !== null || $isNew) {
            if (!is_string($name) || !preg_match(TenantDatabaseNamer::DB_NAME_PATTERN, $name)) {
                $fieldErrors['name'] = 'Must match ' . TenantDatabaseNamer::DB_NAME_PATTERN . '.';
            } else {
                $out['name'] = $name;
            }
        }

        $host = $db['host'] ?? null;
        if ($host !== null || $isNew) {
            $validHost = is_string($host) && $host !== '' && strlen($host) <= 255
                && (filter_var($host, FILTER_VALIDATE_IP) !== false || HostNormalizer::normalize($host) !== null);
            if (!$validHost) {
                $fieldErrors['host'] = 'Must be a hostname or IP address.';
            } else {
                $out['host'] = $host;
            }
        }

        $port = $db['port'] ?? ($isNew ? 3306 : null);
        if ($port !== null) {
            if (!is_int($port) || $port < 1 || $port > 65535) {
                $fieldErrors['port'] = 'Must be an integer between 1 and 65535.';
            } else {
                $out['port'] = $port;
            }
        }

        foreach (['app' => 'db_app_user', 'migrator' => 'db_migrator_user'] as $role => $column) {
            $user = $db[$role . '_user'] ?? null;
            $password = $db[$role . '_password'] ?? null;
            $userChanges = $user !== null && ($isNew || $user !== ($existing[$column] ?? null));

            if ($user !== null || $isNew) {
                if (!is_string($user) || !preg_match(TenantDatabaseNamer::USER_NAME_PATTERN, $user)) {
                    $fieldErrors[$role . '_user'] = 'Must match ' . TenantDatabaseNamer::USER_NAME_PATTERN . '.';
                } else {
                    $out[$role . '_user'] = $user;
                }
            }
            if ($password !== null || $userChanges) {
                if (!is_string($password) || strlen($password) < 16 || strlen($password) > 256) {
                    $fieldErrors[$role . '_password'] = 'Must be a string of 16-256 characters.';
                } else {
                    $out[$role . '_password'] = $password;
                }
            }
        }
        if (isset($out['app_user'], $out['migrator_user']) && $out['app_user'] === $out['migrator_user']) {
            $fieldErrors['migrator_user'] = 'Runtime and migration users must be different accounts.';
        }

        if ($fieldErrors !== []) {
            $errors['database'] = $fieldErrors;
        }

        return $out;
    }

    /**
     * @param mixed $domains `domains` value.
     * @param array<string, mixed> $errors Errors (by reference).
     * @return list<array{host: string, type: string, primary: bool, active: bool}>
     */
    private function validateDomains(mixed $domains, array &$errors): array
    {
        if (!is_array($domains) || $domains === [] || count($domains) > self::MAX_DOMAINS || !array_is_list($domains)) {
            $errors['domains'] = ['_required' => sprintf('Provide 1-%d domains.', self::MAX_DOMAINS)];

            return [];
        }

        $out = [];
        $fieldErrors = [];
        $seen = [];
        $primaries = 0;
        foreach ($domains as $i => $d) {
            $host = is_array($d) && is_string($d['host'] ?? null) ? HostNormalizer::normalize($d['host']) : null;
            $type = is_array($d) ? ($d['type'] ?? null) : null;
            $primary = is_array($d) ? ($d['primary'] ?? false) : false;
            $active = is_array($d) ? ($d['active'] ?? true) : true;

            if ($host === null) {
                $fieldErrors[$i]['host'] = 'Must be a valid hostname.';
                continue;
            }
            if (in_array($host, $this->platformHosts, true)) {
                $fieldErrors[$i]['host'] = 'A platform host cannot be assigned to a store.';
                continue;
            }
            if (isset($seen[$host])) {
                $fieldErrors[$i]['host'] = 'Duplicate host.';
                continue;
            }
            if (!in_array($type, self::DOMAIN_TYPES, true)) {
                $fieldErrors[$i]['type'] = 'Must be one of: ' . implode(', ', self::DOMAIN_TYPES) . '.';
                continue;
            }
            if (!is_bool($primary) || !is_bool($active)) {
                $fieldErrors[$i]['primary'] = '"primary" and "active" must be booleans.';
                continue;
            }
            $seen[$host] = true;
            $primaries += $primary ? 1 : 0;
            $out[] = ['host' => $host, 'type' => (string)$type, 'primary' => $primary, 'active' => $active];
        }
        if ($fieldErrors === [] && $primaries !== 1) {
            $fieldErrors['_primary'] = 'Exactly one domain must be primary.';
        }
        if ($fieldErrors !== []) {
            $errors['domains'] = $fieldErrors;
        }

        return $out;
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param list<string> $hosts Hosts.
     * @param int|null $tenantId Current tenant id.
     * @return void
     */
    private function assertHostsFree(Connection $db, array $hosts, ?int $tenantId): void
    {
        if ($hosts === []) {
            return;
        }
        $params = [];
        $placeholders = [];
        foreach ($hosts as $i => $host) {
            $placeholders[] = ':h' . $i;
            $params['h' . $i] = $host;
        }
        $sql = 'SELECT host FROM tenant_domains WHERE host IN (' . implode(', ', $placeholders) . ')';
        if ($tenantId !== null) {
            $sql .= ' AND tenant_id <> :tid';
            $params['tid'] = $tenantId;
        }
        $taken = $db->execute($sql, $params)->fetchAll('assoc');
        if ($taken !== []) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'One or more hosts are already registered to another tenant.',
                409,
                ['hosts' => array_map(static fn(array $r): string => (string)$r['host'], $taken)],
            );
        }
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param string $dbName DB name.
     * @return void
     */
    private function assertDbNameFree(Connection $db, string $dbName): void
    {
        $row = $db->execute('SELECT 1 FROM tenants WHERE db_name = :n', ['n' => $dbName])->fetch();
        if ($row !== false) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'The database name is already registered to another tenant.',
                409,
            );
        }
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param string $uuid Uuid.
     * @param array<string, mixed> $data Validated data.
     * @param string $now Timestamp.
     * @return int New id.
     */
    private function insertTenant(Connection $db, string $uuid, array $data, string $now): int
    {
        $d = $data['database'];
        $db->execute(
            'INSERT INTO tenants (uuid, display_name, status, db_name, db_host, db_port, db_app_user,'
            . ' db_app_password_enc, db_migrator_user, db_migrator_password_enc, registry_version,'
            . ' synced_at, created, modified) VALUES (:uuid, :dn, :st, :name, :host, :port, :au, :ap, :mu, :mp,'
            . ' :ver, :s, :c, :m)',
            [
                'uuid' => $uuid,
                'dn' => $data['display_name'],
                'st' => $data['status'],
                'name' => $d['name'],
                'host' => $d['host'],
                'port' => $d['port'],
                'au' => $d['app_user'],
                'ap' => $this->cipher->encrypt($d['app_password']),
                'mu' => $d['migrator_user'],
                'mp' => $this->cipher->encrypt($d['migrator_password']),
                'ver' => $data['registry_version'],
                's' => $now,
                'c' => $now,
                'm' => $now,
            ],
        );

        return (int)$db->getDriver()->lastInsertId();
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param int $id Tenant id.
     * @param array<string, mixed> $data Validated data.
     * @param string $now Timestamp.
     * @return void
     */
    private function updateTenant(Connection $db, int $id, array $data, string $now): void
    {
        $set = [
            'display_name = :dn',
            'status = :st',
            'registry_version = :ver',
            'synced_at = :s',
            'modified = :m',
        ];
        $params = [
            'dn' => $data['display_name'],
            'st' => $data['status'],
            'ver' => $data['registry_version'],
            's' => $now,
            'm' => $now,
            'id' => $id,
        ];
        $d = $data['database'];
        $map = [
            'host' => ['db_host', false],
            'port' => ['db_port', false],
            'app_user' => ['db_app_user', false],
            'app_password' => ['db_app_password_enc', true],
            'migrator_user' => ['db_migrator_user', false],
            'migrator_password' => ['db_migrator_password_enc', true],
        ];
        foreach ($map as $field => [$column, $encrypt]) {
            if (array_key_exists($field, $d)) {
                $set[] = $column . ' = :' . $field;
                $params[$field] = $encrypt ? $this->cipher->encrypt($d[$field]) : $d[$field];
            }
        }
        $db->execute('UPDATE tenants SET ' . implode(', ', $set) . ' WHERE id = :id', $params);
    }

    /**
     * @param \Cake\Database\Connection $db Connection.
     * @param int $tenantId Tenant id.
     * @param list<array{host: string, type: string, primary: bool, active: bool}> $domains Domains.
     * @param string $now Timestamp.
     * @return void
     */
    private function replaceDomains(Connection $db, int $tenantId, array $domains, string $now): void
    {
        $db->execute('DELETE FROM tenant_domains WHERE tenant_id = :id', ['id' => $tenantId]);
        foreach ($domains as $d) {
            $db->execute(
                'INSERT INTO tenant_domains (tenant_id, host, domain_type, is_primary, is_active, created, modified)'
                . ' VALUES (:tid, :host, :type, :primary, :active, :c, :m)',
                [
                    'tid' => $tenantId,
                    'host' => $d['host'],
                    'type' => $d['type'],
                    'primary' => $d['primary'] ? 1 : 0,
                    'active' => $d['active'] ? 1 : 0,
                    'c' => $now,
                    'm' => $now,
                ],
            );
        }
    }
}
