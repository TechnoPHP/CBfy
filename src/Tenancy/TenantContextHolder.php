<?php
declare(strict_types=1);

namespace App\Tenancy;

use LogicException;

/**
 * Process-wide "current tenant" (one request or one job at a time).
 *
 * Set only by TenantResolutionMiddleware and TenantScope, and always cleared by them
 * in `finally`, so a context can never survive into the next request or job.
 * Overwriting a different active tenant is refused: that would be a leak.
 */
final class TenantContextHolder
{
    private static ?TenantContext $current = null;

    /**
     * @param \App\Tenancy\TenantContext $context Context.
     * @return void
     * @throws \LogicException When another tenant is already active.
     */
    public static function set(TenantContext $context): void
    {
        if (self::$current !== null && self::$current->uuid !== $context->uuid) {
            throw new LogicException('A different tenant context is already active; clear it first.');
        }
        self::$current = $context;
    }

    /**
     * @return \App\Tenancy\TenantContext|null
     */
    public static function current(): ?TenantContext
    {
        return self::$current;
    }

    /**
     * @return \App\Tenancy\TenantContext
     * @throws \App\Tenancy\Exception\TenantRequiredException When no tenant is active.
     */
    public static function require(): TenantContext
    {
        return self::$current ?? throw new Exception\TenantRequiredException();
    }

    /**
     * @return void
     */
    public static function clear(): void
    {
        self::$current = null;
    }
}
