<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Process-wide holder for the current request's correlation id.
 *
 * Set and cleared by RequestIdMiddleware (in a finally block) so the value cannot
 * leak into a later request handled by the same PHP worker. Used by logging, which
 * has no access to the request object. Do NOT store tenant data here; tenant context
 * gets its own request-scoped design in Phase 02.
 */
final class RequestContext
{
    private static ?string $requestId = null;

    /**
     * Set request id.
     *
     * @param string|null $requestId Request id.
     * @return void
     */
    public static function setRequestId(?string $requestId): void
    {
        self::$requestId = $requestId;
    }

    /**
     * Request id.
     *
     * @return string|null
     */
    public static function requestId(): ?string
    {
        return self::$requestId;
    }

    /**
     * Clear.
     *
     * @return void
     */
    public static function clear(): void
    {
        self::$requestId = null;
    }
}
