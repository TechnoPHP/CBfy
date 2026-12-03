<?php
declare(strict_types=1);

namespace App\Tenancy\Registry;

use App\Tenancy\TenantContext;
use App\Tenancy\TenantStatus;

/**
 * A tenant as held by the local registry. Passwords stay ENCRYPTED here; they are
 * decrypted only by TenantConnectionManager at first use. Safe to cache.
 */
final class TenantRecord
{
    /**
     * @param int $id Core DB id.
     * @param string $uuid Onboarding tenant uuid.
     * @param string|null $displayName Store name.
     * @param \App\Tenancy\TenantStatus $status Normalised status.
     * @param string|null $primaryHost Primary active host, if any.
     * @param string $dbName Tenant database name.
     * @param string $dbHost Tenant database host.
     * @param int $dbPort Tenant database port.
     * @param string $appUser Runtime (DML) user.
     * @param string $appPasswordEnc Encrypted runtime password.
     * @param string $migratorUser Migration (DDL) user.
     * @param string $migratorPasswordEnc Encrypted migration password.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly ?string $displayName,
        public readonly TenantStatus $status,
        public readonly ?string $primaryHost,
        public readonly string $dbName,
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $appUser,
        public readonly string $appPasswordEnc,
        public readonly string $migratorUser,
        public readonly string $migratorPasswordEnc,
    ) {
    }

    /**
     * Request/worker context for this tenant (no credentials).
     *
     * @param string|null $host Host that resolved to this tenant (null in workers).
     * @return \App\Tenancy\TenantContext
     */
    public function toContext(?string $host): TenantContext
    {
        return new TenantContext(
            $this->id,
            $this->uuid,
            $this->displayName,
            $this->status,
            $host,
            $this->primaryHost,
            $this->dbName,
        );
    }

    /**
     * @return array<string, mixed> Cache representation.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'display_name' => $this->displayName,
            'status' => $this->status->value,
            'primary_host' => $this->primaryHost,
            'db_name' => $this->dbName,
            'db_host' => $this->dbHost,
            'db_port' => $this->dbPort,
            'db_app_user' => $this->appUser,
            'db_app_password_enc' => $this->appPasswordEnc,
            'db_migrator_user' => $this->migratorUser,
            'db_migrator_password_enc' => $this->migratorPasswordEnc,
        ];
    }

    /**
     * @param array<string, mixed> $row Cache representation or DB row.
     * @return self
     */
    public static function fromArray(array $row): self
    {
        return new self(
            (int)$row['id'],
            (string)$row['uuid'],
            isset($row['display_name']) ? (string)$row['display_name'] : null,
            TenantStatus::from((string)$row['status']),
            isset($row['primary_host']) ? (string)$row['primary_host'] : null,
            (string)$row['db_name'],
            (string)$row['db_host'],
            (int)$row['db_port'],
            (string)$row['db_app_user'],
            (string)$row['db_app_password_enc'],
            (string)$row['db_migrator_user'],
            (string)$row['db_migrator_password_enc'],
        );
    }

    /**
     * Never print encrypted credentials through debug()/var_dump().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'dbName' => $this->dbName,
            'credentials' => '[REDACTED]',
        ];
    }
}
