<?php
declare(strict_types=1);

namespace App\Tenancy\Provisioning;

use App\Core\EnvironmentGuard;
use App\Tenancy\TenantDatabaseNamer;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use SensitiveParameter;

/**
 * DEVELOPMENT/TEST ONLY: creates a tenant database and its two MySQL accounts.
 *
 * In production the Onboarding app does this (docs/REGISTRY_CONTRACT.md); this class
 * refuses to run outside APP_ENV development/test.
 *
 * - <db>          utf8mb4 database
 * - <user>_app    SELECT, INSERT, UPDATE, DELETE on <db>.*            (runtime, DML only)
 * - <user>_mig    DML + CREATE, ALTER, DROP, INDEX, REFERENCES, ...  (migrations)
 *
 * GRANT statements escape "_" (a LIKE wildcard in MySQL grant database names), so a grant
 * on tnt_a_b can never also match a database such as tnt_aXb.
 */
final class DevTenantProvisioner
{
    private const APP_PRIVILEGES = 'SELECT, INSERT, UPDATE, DELETE';
    private const MIGRATOR_PRIVILEGES = 'SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,'
        . ' CREATE VIEW, SHOW VIEW, LOCK TABLES';

    /**
     * @param \PDO $admin Connection as the provisioner account.
     * @param string $userHost Host part of created accounts.
     */
    public function __construct(private readonly PDO $admin, private readonly string $userHost = 'localhost')
    {
        if (!preg_match('/^[A-Za-z0-9.%_-]{1,255}$/', $userHost)) {
            throw new InvalidArgumentException('Invalid account host.');
        }
    }

    /**
     * @param string $appEnv APP_ENV.
     * @param string $host DB host.
     * @param int $port DB port.
     * @param string|null $username Provisioner user.
     * @param string|null $password Provisioner password.
     * @param string $userHost Host part for created accounts.
     * @return self
     */
    public static function connect(
        string $appEnv,
        string $host,
        int $port,
        ?string $username,
        #[SensitiveParameter]
        ?string $password,
        string $userHost,
    ): self {
        if (!in_array($appEnv, EnvironmentGuard::RELAXED_ENVIRONMENTS, true)) {
            throw new RuntimeException('Tenant dev provisioning is only available in development/test.');
        }
        if (!$username || !$password) {
            throw new RuntimeException('TENANT_PROVISIONER_USERNAME / TENANT_PROVISIONER_PASSWORD are not set.');
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );

        return new self($pdo, $userHost);
    }

    /**
     * @param string $dbName Database name.
     * @return bool
     */
    public function databaseExists(string $dbName): bool
    {
        $stmt = $this->admin->prepare('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?');
        $stmt->execute([$dbName]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Creates (or resets) the database and accounts. Existing accounts get NEW passwords.
     *
     * @param string $dbName Database name (tnt_*).
     * @param string $appUser Runtime account.
     * @param string $migratorUser Migration account.
     * @return array{app_password: string, migrator_password: string}
     */
    public function provision(string $dbName, string $appUser, string $migratorUser): array
    {
        $this->assertNames($dbName, $appUser, $migratorUser);
        $passwords = [
            'app_password' => bin2hex(random_bytes(24)),
            'migrator_password' => bin2hex(random_bytes(24)),
        ];

        $this->admin->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci',
            $dbName,
        ));
        $grantDb = str_replace('_', '\_', $dbName);
        foreach (
            [
                [$appUser, $passwords['app_password'], self::APP_PRIVILEGES],
                [$migratorUser, $passwords['migrator_password'], self::MIGRATOR_PRIVILEGES],
            ] as [$user, $password, $privileges]
        ) {
            $account = $this->account($user);
            $quoted = $this->admin->quote($password);
            $this->admin->exec("CREATE USER IF NOT EXISTS {$account} IDENTIFIED BY {$quoted}");
            $this->admin->exec("ALTER USER {$account} IDENTIFIED BY {$quoted}");
            $this->admin->exec("GRANT {$privileges} ON `{$grantDb}`.* TO {$account}");
        }

        return $passwords;
    }

    /**
     * Drops the database and accounts (dev/test cleanup).
     *
     * @param string $dbName Database.
     * @param string $appUser Runtime account.
     * @param string $migratorUser Migration account.
     * @return void
     */
    public function drop(string $dbName, string $appUser, string $migratorUser): void
    {
        $this->assertNames($dbName, $appUser, $migratorUser);
        $this->admin->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $dbName));
        foreach ([$appUser, $migratorUser] as $user) {
            $this->admin->exec('DROP USER IF EXISTS ' . $this->account($user));
        }
    }

    /**
     * @param string $user User.
     * @return string Quoted account 'user'@'host'.
     */
    private function account(string $user): string
    {
        return sprintf("'%s'@'%s'", $user, $this->userHost);
    }

    /**
     * @param string $dbName Database.
     * @param string ...$users Users.
     * @return void
     */
    private function assertNames(string $dbName, string ...$users): void
    {
        if (!preg_match(TenantDatabaseNamer::DB_NAME_PATTERN, $dbName)) {
            throw new InvalidArgumentException('Invalid tenant database name.');
        }
        foreach ($users as $user) {
            if (!preg_match(TenantDatabaseNamer::USER_NAME_PATTERN, $user)) {
                throw new InvalidArgumentException('Invalid tenant account name.');
            }
        }
    }
}
