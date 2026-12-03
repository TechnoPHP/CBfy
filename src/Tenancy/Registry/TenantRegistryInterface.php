<?php
declare(strict_types=1);

namespace App\Tenancy\Registry;

/**
 * Read side of the tenant registry.
 *
 * Implementations throw \App\Tenancy\Exception\RegistryUnavailableException when the
 * registry cannot be read, so callers can fail closed instead of treating an outage as
 * "unknown host".
 */
interface TenantRegistryInterface
{
    /**
     * @param string $host Normalised host (HostNormalizer).
     * @return \App\Tenancy\Registry\TenantRecord|null Null for unknown hosts and inactive domains.
     */
    public function findByHost(string $host): ?TenantRecord;

    /**
     * @param string $uuid Tenant uuid.
     * @return \App\Tenancy\Registry\TenantRecord|null
     */
    public function findByUuid(string $uuid): ?TenantRecord;
}
