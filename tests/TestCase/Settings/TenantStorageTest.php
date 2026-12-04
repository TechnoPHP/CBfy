<?php
declare(strict_types=1);

namespace App\Test\TestCase\Settings;

use App\Storage\TenantStorage;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use Cake\TestSuite\TestCase;
use GuzzleHttp\Psr7\Utils;
use InvalidArgumentException;

/**
 * Store media storage stays inside "<store uuid>/" of the platform bucket (P4-D2/P4-D3).
 */
class TenantStorageTest extends TestCase
{
    private const UUID = 'aaaa-bbbb-1111';

    /**
     * @param list<\Aws\CommandInterface> $seen
     */
    private function storage(array &$seen, ?string $cdn = null): TenantStorage
    {
        $mock = new MockHandler();
        $store = [];
        $handler = function (CommandInterface $command) use (&$seen, &$store): Result {
            $seen[] = $command;
            $key = (string)$command['Key'];

            return match ($command->getName()) {
                'PutObject' => (function () use (&$store, $key, $command): Result {
                    $store[$key] = (string)$command['Body'];

                    return new Result([]);
                })(),
                'GetObject' => new Result(['Body' => Utils::streamFor($store[$key] ?? '')]),
                default => new Result([]),
            };
        };
        for ($i = 0; $i < 10; $i++) {
            $mock->append($handler);
        }
        $client = new S3Client([
            'region' => 'us-east-1',
            'version' => '2006-03-01',
            'credentials' => ['key' => 'k', 'secret' => 's'],
            'handler' => $mock,
        ]);

        return new TenantStorage($client, 'platform-bucket', self::UUID, $cdn);
    }

    public function testEveryKeyIsInsideTheStoreFolder(): void
    {
        $seen = [];
        $storage = $this->storage($seen);
        $this->assertSame(self::UUID . '/', $storage->prefix());
        $storage->put('products/1/main.webp', 'IMG', 'image/webp');
        $this->assertSame('IMG', $storage->get('products/1/main.webp'));
        $storage->delete('products/1/main.webp');
        $this->assertSame(['PutObject', 'GetObject', 'DeleteObject'], array_map(fn($c) => $c->getName(), $seen));
        foreach ($seen as $command) {
            $this->assertSame('platform-bucket', $command['Bucket']);
            $this->assertSame(self::UUID . '/products/1/main.webp', $command['Key']);
        }
    }

    public function testRefusesPathsThatCouldLeaveTheFolder(): void
    {
        $seen = [];
        $storage = $this->storage($seen);
        foreach (['../other/x.png', 'a/../../x', '/abs.png', 'a\\b.png', '', 'other-uuid/../x', "a\0b", 'a//b', './a'] as $path) {
            try {
                $storage->key($path);
                $this->fail("accepted {$path}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $seen);
    }

    public function testUrls(): void
    {
        $seen = [];
        $this->assertSame(
            'https://cdn.example.com/' . self::UUID . '/products/a-b.png',
            $this->storage($seen, 'https://cdn.example.com')->url('products/a-b.png'),
        );
        $signed = $this->storage($seen)->url('products/a.png');
        $this->assertStringContainsString('platform-bucket', $signed);
        $this->assertStringContainsString(self::UUID . '/products/a.png', $signed);
        $this->assertStringContainsString('X-Amz-Signature=', $signed);
    }

    public function testBuiltFromTheStoresOwnSettings(): void
    {
        $storage = TenantStorage::fromSettings(
            ['bucket' => 'store-bucket', 'region' => 'ap-south-1', 'folder' => 'shop/media/', 'cdn_url' => ''],
            ['access_key_id' => 'AKIAEXAMPLE', 'secret_access_key' => 'secret'],
        );
        $this->assertSame('shop/media/', $storage->prefix());
        $this->assertStringContainsString('store-bucket', $storage->url('a.png'));
        $this->assertStringContainsString('shop/media/a.png', $storage->url('a.png'));

        $root = TenantStorage::fromSettings(
            ['bucket' => 'b', 'region' => 'us-east-1', 'folder' => '', 'cdn_url' => 'https://cdn.example.com/'],
            ['access_key_id' => 'k', 'secret_access_key' => 's'],
        );
        $this->assertSame('', $root->prefix());
        $this->assertSame('https://cdn.example.com/a.png', $root->url('a.png'));

        $this->assertFalse(TenantStorage::validFolder('../x'));
        $this->assertFalse(TenantStorage::validFolder('a//b'));
        $this->assertTrue(TenantStorage::validFolder('a/b-c_1'));
    }
}
