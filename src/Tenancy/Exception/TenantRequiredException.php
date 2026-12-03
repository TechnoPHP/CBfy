<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

/**
 * A tenant-only resource was requested without a tenant (e.g. /admin on the platform host).
 * Rendered exactly like an unknown store (404) so the platform host reveals nothing.
 */
class TenantRequiredException extends TenantNotFoundException
{
}
