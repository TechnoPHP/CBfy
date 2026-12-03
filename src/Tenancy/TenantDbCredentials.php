<?php
declare(strict_types=1);

namespace App\Tenancy;

use SensitiveParameter;

/**
 * Decrypted connection details for one tenant database. Lives only in memory, only for
 * the duration of a request/job, and never appears in debug output or stack traces.
 */
final class TenantDbCredentials
{
    private const REDACTED = '[REDACTED]';

    /**
     * @param string $host DB host.
     * @param int $port DB port.
     * @param string $database DB name.
     * @param string $username DB user.
     * @param string $password DB password (plaintext).
     */
    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $database,
        public readonly string $username,
        #[SensitiveParameter]
        public readonly string $password,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['database' => $this->database, 'password' => self::REDACTED];
    }
}
