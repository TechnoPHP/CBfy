<?php
declare(strict_types=1);

namespace App\Service\Health;

use Cake\Database\Connection;
use Cake\Log\Log;
use Throwable;

/**
 * Verifies the core database answers a trivial query.
 *
 * Connect timeout comes from the datasource (PDO::ATTR_TIMEOUT). On failure the
 * exception is logged (class + message, internal only) and a bare "fail" is returned.
 */
final class DatabaseHealthCheck implements HealthCheckInterface
{
    /**
     * Constructor.
     *
     * @param \Cake\Database\Connection $connection Connection.
     * @param string $name Name.
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $name = 'database',
    ) {
    }

    /**
     * Name.
     *
     * @return string
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Check.
     *
     * @return \App\Service\Health\HealthCheckResult
     */
    public function check(): HealthCheckResult
    {
        $start = hrtime(true);
        try {
            $value = $this->connection->execute('SELECT 1')->fetchColumn(0);
            $ok = (int)$value === 1;
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['check' => $this->name, 'exception' => $e]);
            $ok = false;
        }
        $durationMs = (int)round((hrtime(true) - $start) / 1_000_000);

        return $ok
            ? HealthCheckResult::ok($this->name, $durationMs)
            : HealthCheckResult::fail($this->name, $durationMs);
    }
}
