<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Tenancy\Exception\TenantNotFoundException;
use App\Tenancy\Exception\TenantStateException;
use App\Tenancy\Exception\TenantSuspendedException;
use App\Tenancy\Exception\TenantUnavailableException;

/**
 * What happens to a request/job for a tenant in each status (docs/TENANT_ARCHITECTURE.md).
 *
 * | status               | result                                  |
 * |----------------------|-----------------------------------------|
 * | active               | served                                  |
 * | provisioning         | 503 TENANT_UNAVAILABLE ("being set up") |
 * | error                | 503 TENANT_UNAVAILABLE                  |
 * | suspended            | 503 TENANT_SUSPENDED (P2-D4)            |
 * | terminated           | 404 TENANT_NOT_FOUND                    |
 */
final class TenantStatusPolicy
{
    /**
     * @param \App\Tenancy\TenantStatus $status Status.
     * @param string|null $storeName Display name (shown on 503 pages only).
     * @return \App\Tenancy\Exception\TenantStateException|null Null when the tenant may be served.
     */
    public static function rejectionFor(TenantStatus $status, ?string $storeName = null): ?TenantStateException
    {
        return match ($status) {
            TenantStatus::Active => null,
            TenantStatus::Provisioning => new TenantUnavailableException(
                'This store is being set up. Please try again shortly.',
                $storeName,
                'setting_up',
            ),
            TenantStatus::Error => new TenantUnavailableException(storeName: $storeName),
            TenantStatus::Suspended => new TenantSuspendedException($storeName),
            TenantStatus::Terminated => new TenantNotFoundException(),
        };
    }
}
