<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Tenancy\Exception\RegistryUnavailableException;
use App\Tenancy\Registry\CachedTenantRegistry;
use App\Tenancy\Registry\TenantRecord;
use App\Tenancy\TenantStatus;
use App\Test\TestSuite\FakeTenantRegistry;
use Cake\Cache\Cache;
use Cake\TestSuite\TestCase;

/**
 * Registry caching and outage behaviour (acceptance: "registry outage behaviour safe").
 */
class CachedTenantRegistryTest extends TestCase
{
    private int $now = 1_000_000;

    private FakeTenantRegistry $inner;

    private CachedTenantRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('tenant_registry');
        $this->inner = new FakeTenantRegistry();
        $this->registry = new CachedTenantRegistry($this->inner, 'tenant_registry', 60, 30, 600, fn(): int => $this->now);
    }

    public static function record(string $uuid = 'u-1', TenantStatus $status = TenantStatus::Active): TenantRecord
    {
        return new TenantRecord(1, $uuid, 'Store', $status, 'a.test.local', 'tnt_a', '127.0.0.1', 3306, 'tnt_a_app', 'v1:enc', 'tnt_a_mig', 'v1:enc2');
    }

    public function testKnownHostIsCachedForTtl(): void
    {
        $this->inner->records['a.test.local'] = self::record();
        $this->assertSame('u-1', $this->registry->findByHost('a.test.local')?->uuid);
        $this->now += 59;
        $this->registry->findByHost('a.test.local');
        $this->assertSame(1, $this->inner->calls);

        $this->now += 2;
        $this->registry->findByHost('a.test.local');
        $this->assertSame(2, $this->inner->calls);
    }

    public function testUnknownHostIsNegativelyCachedFor30Seconds(): void
    {
        $this->assertNull($this->registry->findByHost('nope.test.local'));
        $this->now += 29;
        $this->assertNull($this->registry->findByHost('nope.test.local'));
        $this->assertSame(1, $this->inner->calls);
        $this->now += 2;
        $this->registry->findByHost('nope.test.local');
        $this->assertSame(2, $this->inner->calls);
    }

    public function testStaleRecordServedDuringOutageForUpTo10Minutes(): void
    {
        $this->inner->records['a.test.local'] = self::record();
        $this->registry->findByHost('a.test.local');

        $this->inner->down = true;
        $this->now += 599;
        $this->assertSame('u-1', $this->registry->findByHost('a.test.local')?->uuid);

        $this->now += 2;
        $this->expectException(RegistryUnavailableException::class);
        $this->registry->findByHost('a.test.local');
    }

    public function testUnknownHostIsNeverServedFromStaleDataDuringOutage(): void
    {
        $this->registry->findByHost('nope.test.local');
        $this->inner->down = true;
        $this->now += 31;
        $this->expectException(RegistryUnavailableException::class);
        $this->registry->findByHost('nope.test.local');
    }

    public function testOutageWithoutCacheFailsClosed(): void
    {
        $this->inner->down = true;
        $this->expectException(RegistryUnavailableException::class);
        $this->registry->findByHost('a.test.local');
    }

    public function testInvalidateForcesFreshLookup(): void
    {
        $this->inner->records['a.test.local'] = self::record();
        $this->registry->findByHost('a.test.local');
        $this->inner->records['a.test.local'] = self::record('u-1', TenantStatus::Suspended);

        $this->registry->invalidate(['a.test.local'], ['u-1']);
        $this->assertSame(TenantStatus::Suspended, $this->registry->findByHost('a.test.local')?->status);
    }

    public function testCachedValueKeepsCredentialsEncrypted(): void
    {
        $this->inner->records['a.test.local'] = self::record();
        $this->registry->findByHost('a.test.local');
        $entry = Cache::read(CachedTenantRegistry::hostKey('a.test.local'), 'tenant_registry');
        $this->assertIsArray($entry);
        $this->assertSame('v1:enc', $entry['record']['db_app_password_enc']);
    }
}
