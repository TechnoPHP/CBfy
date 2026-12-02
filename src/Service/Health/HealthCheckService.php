<?php
declare(strict_types=1);

namespace App\Service\Health;

/**
 * Runs all registered readiness checks.
 *
 * Registered in Application::services(). Add new dependencies (cache, queue, the
 * tenant registry in Phase 02) by adding HealthCheckInterface implementations there.
 */
final class HealthCheckService
{
    /**
     * @var list<\App\Service\Health\HealthCheckInterface>
     */
    private readonly array $checks;

    /**
     * @param iterable<\App\Service\Health\HealthCheckInterface> $checks Checks to run, in order.
     */
    public function __construct(iterable $checks)
    {
        $list = [];
        foreach ($checks as $check) {
            $list[] = $check;
        }
        $this->checks = $list;
    }

    /**
     * @return array{status: string, checks: list<array{name: string, status: string, duration_ms: int}>}
     */
    public function readiness(): array
    {
        $results = [];
        $allOk = true;
        foreach ($this->checks as $check) {
            $result = $check->check();
            $allOk = $allOk && $result->isOk();
            $results[] = $result->toArray();
        }

        return [
            'status' => $allOk ? HealthCheckResult::STATUS_OK : HealthCheckResult::STATUS_FAIL,
            'checks' => $results,
        ];
    }
}
