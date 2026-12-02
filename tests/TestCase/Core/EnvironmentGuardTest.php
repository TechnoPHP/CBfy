<?php
declare(strict_types=1);

namespace App\Test\TestCase\Core;

use App\Core\EnvironmentGuard;
use Cake\TestSuite\TestCase;
use RuntimeException;

class EnvironmentGuardTest extends TestCase
{
    private const GOOD_SALT = 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2';

    public function testDevelopmentAllowsDebugAndHttp(): void
    {
        $this->assertSame([], EnvironmentGuard::problems('development', true, self::GOOD_SALT, 'http://shopify.local'));
        $this->assertSame([], EnvironmentGuard::problems('test', true, self::GOOD_SALT, null));
    }

    public function testPlaceholderOrShortSaltIsRejectedEverywhere(): void
    {
        $this->assertCount(1, EnvironmentGuard::problems('development', true, '__SALT__', null));
        $this->assertCount(1, EnvironmentGuard::problems('development', true, 'short', null));
        $this->assertCount(1, EnvironmentGuard::problems('development', true, '', null));
    }

    public function testProductionRequiresDebugOffAndHttpsBaseUrl(): void
    {
        $problems = EnvironmentGuard::problems('production', true, self::GOOD_SALT, 'http://shop.example');
        $this->assertCount(2, $problems);

        $this->assertSame([], EnvironmentGuard::problems('production', false, self::GOOD_SALT, 'https://shop.example'));
    }

    public function testUnknownEnvironmentIsTreatedAsProduction(): void
    {
        $this->assertNotSame([], EnvironmentGuard::problems('prod', true, self::GOOD_SALT, null));
    }

    public function testAssertSafeThrowsWithoutLeakingSalt(): void
    {
        try {
            EnvironmentGuard::assertSafe('production', false, 'tiny-secret', null);
            $this->fail('Expected exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SECURITY_SALT', $e->getMessage());
            $this->assertStringNotContainsString('tiny-secret', $e->getMessage());
            $this->assertStringNotContainsString('tiny-secret', $e->getTraceAsString());
        }
    }
}
