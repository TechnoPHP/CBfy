<?php
declare(strict_types=1);

namespace App\Tenancy\Registry;

use App\Tenancy\Exception\RegistryUnavailableException;
use Cake\Cache\Cache;
use Cake\Log\Log;
use Closure;
use Throwable;

/**
 * Cache decorator for the tenant registry with stale-if-error.
 *
 * - Known tenant: fresh for `ttl` seconds (60).
 * - Unknown host: fresh for `negativeTtl` seconds (30); protects the DB from random-host floods.
 * - Registry down: a cached KNOWN tenant is served for up to `staleIfError` seconds (600)
 *   after it was fetched; after that, or for unknown hosts, the outage propagates (fail closed).
 * - Cached values hold credentials still encrypted.
 * - invalidate() is called by the registry writer on every accepted push.
 */
final class CachedTenantRegistry implements TenantRegistryInterface
{
    private Closure $clock;

    /**
     * @param \App\Tenancy\Registry\TenantRegistryInterface $inner Source registry.
     * @param string $cacheConfig Cache config name.
     * @param int $ttl Positive TTL (s).
     * @param int $negativeTtl Negative TTL (s).
     * @param int $staleIfError Max age (s) of a record served while the source is down.
     * @param \Closure|null $clock Returns the current unix time (tests).
     */
    public function __construct(
        private readonly TenantRegistryInterface $inner,
        private readonly string $cacheConfig = 'tenant_registry',
        private readonly int $ttl = 60,
        private readonly int $negativeTtl = 30,
        private readonly int $staleIfError = 600,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * @inheritDoc
     */
    public function findByHost(string $host): ?TenantRecord
    {
        return $this->lookup(self::hostKey($host), fn(): ?TenantRecord => $this->inner->findByHost($host));
    }

    /**
     * @inheritDoc
     */
    public function findByUuid(string $uuid): ?TenantRecord
    {
        return $this->lookup(self::uuidKey($uuid), fn(): ?TenantRecord => $this->inner->findByUuid($uuid));
    }

    /**
     * Drops cached entries so the next lookup reads the source.
     *
     * @param list<string> $hosts Normalised hosts (old and new).
     * @param list<string> $uuids Tenant uuids.
     * @return void
     */
    public function invalidate(array $hosts, array $uuids = []): void
    {
        $keys = array_merge(
            array_map(self::hostKey(...), $hosts),
            array_map(self::uuidKey(...), $uuids),
        );
        foreach ($keys as $key) {
            try {
                Cache::delete($key, $this->cacheConfig);
            } catch (Throwable $e) {
                Log::warning('Tenant registry cache invalidation failed', ['exception' => $e]);
            }
        }
    }

    /**
     * @param string $key Cache key.
     * @param \Closure(): (\App\Tenancy\Registry\TenantRecord|null) $load Source lookup.
     * @return \App\Tenancy\Registry\TenantRecord|null
     */
    private function lookup(string $key, Closure $load): ?TenantRecord
    {
        $now = ($this->clock)();
        $entry = $this->read($key);
        if ($entry !== null) {
            $age = $now - $entry['at'];
            $freshFor = $entry['record'] === null ? $this->negativeTtl : $this->ttl;
            if ($age >= 0 && $age < $freshFor) {
                return $entry['record'] === null ? null : TenantRecord::fromArray($entry['record']);
            }
        }

        try {
            $record = $load();
        } catch (RegistryUnavailableException $e) {
            if ($entry !== null && $entry['record'] !== null && $now - $entry['at'] < $this->staleIfError) {
                Log::warning('Tenant registry unavailable; serving cached record (stale-if-error)', [
                    'tenant_uuid' => $entry['record']['uuid'] ?? null,
                    'age_seconds' => $now - $entry['at'],
                ]);

                return TenantRecord::fromArray($entry['record']);
            }
            throw $e;
        }

        try {
            Cache::write($key, ['at' => $now, 'record' => $record?->toArray()], $this->cacheConfig);
        } catch (Throwable $e) {
            Log::warning('Tenant registry cache write failed', ['exception' => $e]);
        }

        return $record;
    }

    /**
     * @param string $key Cache key.
     * @return array{at: int, record: array<string, mixed>|null}|null
     */
    private function read(string $key): ?array
    {
        try {
            $entry = Cache::read($key, $this->cacheConfig);
        } catch (Throwable) {
            return null;
        }
        if (
            !is_array($entry) || !is_int($entry['at'] ?? null)
            || !array_key_exists('record', $entry) || !(is_array($entry['record']) || $entry['record'] === null)
        ) {
            return null;
        }

        /** @var array{at: int, record: array<string, mixed>|null} $entry */
        return $entry;
    }

    /**
     * @param string $host Host.
     * @return string
     */
    public static function hostKey(string $host): string
    {
        return 'host_' . hash('sha256', $host);
    }

    /**
     * @param string $uuid Uuid.
     * @return string
     */
    public static function uuidKey(string $uuid): string
    {
        return 'uuid_' . hash('sha256', $uuid);
    }
}
