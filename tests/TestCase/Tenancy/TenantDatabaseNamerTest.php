<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Tenancy\TenantDatabaseNamer;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The tnt_<websitename> rule (user decision P2-D1, PHASE_02_PLANNING_LOG.md).
 */
class TenantDatabaseNamerTest extends TestCase
{
    private function namer(): TenantDatabaseNamer
    {
        return TenantDatabaseNamer::withBundledList('shopify.local');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function names(): array
    {
        return [
            'www + .com' => ['www.mystore.com', 'tnt_mystore'],
            'bare .com' => ['mystore.com', 'tnt_mystore'],
            '.in' => ['mystore.in', 'tnt_mystore'],
            'multi-part .co.in' => ['mystore.co.in', 'tnt_mystore'],
            'multi-part .co.uk' => ['shop.mystore.co.uk', 'tnt_mystore'],
            'hyphen + case' => ['My-Store.COM', 'tnt_my_store'],
            'digits' => ['store24x7.in', 'tnt_store24x7'],
            'platform subdomain' => ['alpha.shopify.local', 'tnt_alpha'],
            'nested platform subdomain' => ['www.beta.shopify.local', 'tnt_beta'],
            'private suffix (github.io)' => ['mystore.github.io', 'tnt_mystore'],
            'idn' => ['münchen.de', 'tnt_xn_mnchen_3ya'],
        ];
    }

    #[DataProvider('names')]
    public function testDatabaseName(string $host, string $expected): void
    {
        $this->assertSame($expected, $this->namer()->databaseName($host, static fn(): bool => false));
        $this->assertMatchesRegularExpression(TenantDatabaseNamer::DB_NAME_PATTERN, $expected);
    }

    public function testCollisionsGetNumericSuffix(): void
    {
        $taken = ['tnt_mystore', 'tnt_mystore_2'];
        $isTaken = static fn(string $n): bool => in_array($n, $taken, true);

        $this->assertSame('tnt_mystore_3', $this->namer()->databaseName('mystore.in', $isTaken));
        $this->assertSame('tnt_mystore_2', $this->namer()->databaseName('mystore.in', static fn(string $n): bool => $n === 'tnt_mystore'));
    }

    public function testLongNamesFitMysqlLimits(): void
    {
        $label = str_repeat('a', 63);
        $name = $this->namer()->databaseName($label . '.com', static fn(): bool => false);
        $this->assertLessThanOrEqual(64, strlen($name));
        $this->assertMatchesRegularExpression(TenantDatabaseNamer::DB_NAME_PATTERN, $name);

        $withSuffix = $this->namer()->databaseName($label . '.com', static fn(string $n): bool => $n === $name);
        $this->assertLessThanOrEqual(64, strlen($withSuffix));
        $this->assertStringEndsWith('_2', $withSuffix);
    }

    public function testUserNamesAreAtMost32CharsAndDistinct(): void
    {
        $short = TenantDatabaseNamer::userNames('tnt_mystore');
        $this->assertSame(['app' => 'tnt_mystore_app', 'migrator' => 'tnt_mystore_mig'], $short);

        $a = TenantDatabaseNamer::userNames('tnt_' . str_repeat('a', 40) . '_x');
        $b = TenantDatabaseNamer::userNames('tnt_' . str_repeat('a', 40) . '_y');
        foreach ([$a, $b] as $users) {
            foreach ($users as $user) {
                $this->assertLessThanOrEqual(32, strlen($user));
                $this->assertMatchesRegularExpression(TenantDatabaseNamer::USER_NAME_PATTERN, $user);
            }
        }
        $this->assertNotSame($a['app'], $b['app'], 'truncated names must stay unique');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidHosts(): array
    {
        return [
            'bare suffix' => ['co.in'],
            'tld only' => ['com'],
            'ip' => ['127.0.0.1'],
            'garbage' => ['not a host'],
            'empty' => [''],
        ];
    }

    #[DataProvider('invalidHosts')]
    public function testInvalidHostsAreRejected(string $host): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->namer()->databaseName($host, static fn(): bool => false);
    }
}
