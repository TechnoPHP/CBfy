<?php
declare(strict_types=1);

namespace App\Tenancy;

/**
 * The tenant a request or job is running for. Immutable and credential-free, so it
 * can be passed around, logged (uuid only) and inspected safely.
 */
final class TenantContext
{
    /**
     * @param int $id Core DB id.
     * @param string $uuid Tenant uuid (stable public identifier; what jobs carry).
     * @param string|null $displayName Store name.
     * @param \App\Tenancy\TenantStatus $status Status at resolution time.
     * @param string|null $host Host that resolved to this tenant (null in workers).
     * @param string|null $primaryHost Primary host.
     * @param string $dbName Tenant database name (used to verify the connection).
     */
    public function __construct(
        public readonly int $id,
        public readonly string $uuid,
        public readonly ?string $displayName,
        public readonly TenantStatus $status,
        public readonly ?string $host,
        public readonly ?string $primaryHost,
        public readonly string $dbName,
    ) {
    }
}
