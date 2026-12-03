<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Tenancy\HostNormalizer;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class HostNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function hosts(): array
    {
        return [
            'lowercased' => ['MyStore.COM', 'mystore.com'],
            'port stripped' => ['alpha.shopify.local:8080', 'alpha.shopify.local'],
            'trailing dot' => ['mystore.com.', 'mystore.com'],
            'whitespace' => ['  mystore.com ', 'mystore.com'],
            'single label' => ['localhost', 'localhost'],
            'hyphen' => ['my-store.co.in', 'my-store.co.in'],
            'idn to punycode' => ['münchen.de', 'xn--mnchen-3ya.de'],
            'empty' => ['', null],
            'ipv4' => ['127.0.0.1', null],
            'ipv4 with port' => ['10.0.0.1:80', null],
            'ipv6' => ['[::1]:8080', null],
            'underscore' => ['my_store.com', null],
            'empty label' => ['my..store.com', null],
            'leading hyphen' => ['-store.com', null],
            'slash injection' => ['evil.com/path', null],
            'at sign' => ['user@evil.com', null],
            'too long label' => [str_repeat('a', 64) . '.com', null],
            'too long host' => [str_repeat('a.', 127) . 'com', null],
        ];
    }

    #[DataProvider('hosts')]
    public function testNormalize(string $raw, ?string $expected): void
    {
        $this->assertSame($expected, HostNormalizer::normalize($raw));
    }
}
