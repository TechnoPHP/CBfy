<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Health;

use App\Service\Health\HealthCheckInterface;
use App\Service\Health\HealthCheckResult;
use App\Service\Health\HealthCheckService;
use Cake\TestSuite\TestCase;

class HealthCheckServiceTest extends TestCase
{
    public static function fakeCheck(string $name, bool $ok): HealthCheckInterface
    {
        return new class ($name, $ok) implements HealthCheckInterface {
            public function __construct(private string $name, private bool $ok)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function check(): HealthCheckResult
            {
                return $this->ok ? HealthCheckResult::ok($this->name, 1) : HealthCheckResult::fail($this->name, 1);
            }
        };
    }

    public function testAllChecksPass(): void
    {
        $report = (new HealthCheckService([self::fakeCheck('a', true), self::fakeCheck('b', true)]))->readiness();

        $this->assertSame('ok', $report['status']);
        $this->assertSame(['a', 'b'], array_column($report['checks'], 'name'));
    }

    public function testOneFailingCheckFailsReadinessButAllAreReported(): void
    {
        $report = (new HealthCheckService([self::fakeCheck('a', false), self::fakeCheck('b', true)]))->readiness();

        $this->assertSame('fail', $report['status']);
        $this->assertSame(['fail', 'ok'], array_column($report['checks'], 'status'));
    }

    public function testNoChecksIsReady(): void
    {
        $this->assertSame('ok', (new HealthCheckService([]))->readiness()['status']);
    }
}
