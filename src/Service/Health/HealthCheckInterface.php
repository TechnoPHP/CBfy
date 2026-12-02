<?php
declare(strict_types=1);

namespace App\Service\Health;

/**
 * A single readiness dependency check (database, cache, queue, ...).
 *
 * Implementations must be fast (bounded by timeouts), must never throw, and must
 * not put hostnames, credentials or raw error text into the result: the result is
 * returned to unauthenticated callers. Log details instead.
 */
interface HealthCheckInterface
{
    /**
     * Stable, public identifier, e.g. "database".
     */
    public function name(): string;

    /**
     * Check.
     *
     * @return \App\Service\Health\HealthCheckResult
     */
    public function check(): HealthCheckResult;
}
