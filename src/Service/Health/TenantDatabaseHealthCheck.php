<?php
declare(strict_types=1);

namespace App\Service\Health;

use App\Tenancy\TenantConnectionManager;
use Throwable;

/**
 * Readiness check for the current tenant's database (registered only on tenant hosts).
 *
 * Uses TenantConnectionManager, so it also proves the connection reached the expected
 * database. The report shows only the check name, never the database name or user.
 */
final class TenantDatabaseHealthCheck implements HealthCheckInterface
{
    /**
     * @return string
     */
    public function name(): string
    {
        return 'tenant_database';
    }

    /**
     * @return \App\Service\Health\HealthCheckResult
     */
    public function check(): HealthCheckResult
    {
        $start = hrtime(true);
        try {
            $ok = (int)TenantConnectionManager::connection()->execute('SELECT 1')->fetchColumn(0) === 1;
        } catch (Throwable) {
            // TenantConnectionManager already logged the failure (tenant uuid + error code only).
            $ok = false;
        }
        $durationMs = (int)round((hrtime(true) - $start) / 1_000_000);

        return $ok
            ? HealthCheckResult::ok($this->name(), $durationMs)
            : HealthCheckResult::fail($this->name(), $durationMs);
    }
}
