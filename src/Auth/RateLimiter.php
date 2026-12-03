<?php
declare(strict_types=1);

namespace App\Auth;

use App\Error\ApiException;
use App\Tenancy\TenantContextHolder;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\I18n\DateTime;

/**
 * Fixed-window attempt counters for login, password reset, registration and token endpoints.
 *
 * Keys are SHA-256 of tenant uuid + bucket + subject (IP or email), so the cache never holds
 * raw emails and counters of one store never affect another. Bucket names start with the realm
 * (`staff.` / `customer.`), so staff and customer limits never cross (decision P3-D6).
 *
 * Storage is the `rate_limit` cache: per server with the file engine (Redis before scaling out).
 * Counting is not atomic across concurrent requests; per-account lockout is the main guard.
 */
final class RateLimiter
{
    /**
     * @param string $cacheConfig Cache config name.
     */
    public function __construct(private readonly string $cacheConfig = 'rate_limit')
    {
    }

    /**
     * @param string $bucket Bucket name, e.g. `staff.login_ip`.
     * @param string $subject IP or email.
     * @param string $limitName Key under Auth.limits ([max, window]).
     * @return int 0 when allowed, otherwise seconds until the window resets.
     */
    public function retryAfter(string $bucket, string $subject, string $limitName): int
    {
        [$max, $window] = self::limit($limitName);
        $entry = $this->read($bucket, $subject, $window);

        return $entry['count'] >= $max ? max(1, $entry['start'] + $window - self::now()) : 0;
    }

    /**
     * Throws 429 when the limit is already reached.
     *
     * @param string $bucket Bucket.
     * @param string $subject Subject.
     * @param string $limitName Limit name.
     * @return void
     * @throws \App\Error\ApiException
     */
    public function assertAllowed(string $bucket, string $subject, string $limitName): void
    {
        $retry = $this->retryAfter($bucket, $subject, $limitName);
        if ($retry > 0) {
            throw ApiException::rateLimited($retry);
        }
    }

    /**
     * Counts one attempt.
     *
     * @param string $bucket Bucket.
     * @param string $subject Subject.
     * @param string $limitName Limit name.
     * @return void
     */
    public function hit(string $bucket, string $subject, string $limitName): void
    {
        [, $window] = self::limit($limitName);
        $entry = $this->read($bucket, $subject, $window);
        $entry['count']++;
        Cache::write($this->key($bucket, $subject), $entry, $this->cacheConfig);
    }

    /**
     * @param string $bucket Bucket.
     * @param string $subject Subject.
     * @return void
     */
    public function clear(string $bucket, string $subject): void
    {
        Cache::delete($this->key($bucket, $subject), $this->cacheConfig);
    }

    /**
     * @param string $name Limit name.
     * @return array{0: int, 1: int} [max attempts, window seconds]
     */
    public static function limit(string $name): array
    {
        $limit = Configure::read("Auth.limits.{$name}");
        if (!is_array($limit) || count($limit) !== 2) {
            return [10, 3600];
        }

        return [(int)$limit[0], (int)$limit[1]];
    }

    /**
     * @param string $bucket Bucket.
     * @param string $subject Subject.
     * @param int $window Window.
     * @return array{start: int, count: int}
     */
    private function read(string $bucket, string $subject, int $window): array
    {
        $now = self::now();
        $entry = Cache::read($this->key($bucket, $subject), $this->cacheConfig);
        if (!is_array($entry) || !isset($entry['start'], $entry['count']) || $entry['start'] + $window <= $now) {
            return ['start' => $now, 'count' => 0];
        }

        return ['start' => (int)$entry['start'], 'count' => (int)$entry['count']];
    }

    /**
     * @param string $bucket Bucket.
     * @param string $subject Subject.
     * @return string
     */
    private function key(string $bucket, string $subject): string
    {
        $tenant = TenantContextHolder::current()->uuid ?? '-';

        return 'rl_' . hash('sha256', $tenant . '|' . $bucket . '|' . mb_strtolower(trim($subject)));
    }

    /**
     * @return int
     */
    private static function now(): int
    {
        return DateTime::now()->getTimestamp();
    }
}
