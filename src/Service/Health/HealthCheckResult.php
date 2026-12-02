<?php
declare(strict_types=1);

namespace App\Service\Health;

/**
 * Outcome of one health check. Public-safe by construction: name, status, duration.
 */
final class HealthCheckResult
{
    public const STATUS_OK = 'ok';
    public const STATUS_FAIL = 'fail';

    /**
     * Constructor.
     *
     * @param string $name Name.
     * @param string $status Status.
     * @param int $durationMs Duration ms.
     */
    private function __construct(
        public readonly string $name,
        public readonly string $status,
        public readonly int $durationMs,
    ) {
    }

    /**
     * Ok.
     *
     * @param string $name Name.
     * @param int $durationMs Duration ms.
     * @return self
     */
    public static function ok(string $name, int $durationMs): self
    {
        return new self($name, self::STATUS_OK, $durationMs);
    }

    /**
     * Fail.
     *
     * @param string $name Name.
     * @param int $durationMs Duration ms.
     * @return self
     */
    public static function fail(string $name, int $durationMs): self
    {
        return new self($name, self::STATUS_FAIL, $durationMs);
    }

    /**
     * Is ok.
     *
     * @return bool
     */
    public function isOk(): bool
    {
        return $this->status === self::STATUS_OK;
    }

    /**
     * @return array{name: string, status: string, duration_ms: int}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'status' => $this->status, 'duration_ms' => $this->durationMs];
    }
}
