<?php
declare(strict_types=1);

namespace App\Test\TestSuite;

use App\Storage\TenantStorage;
use App\Storage\TenantStorageFactory;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;

/**
 * Helpers for Phase 06 (CMS) HTTP tests: pages through the admin API, HTML requests to the
 * storefront, media rows, and the store's S3 replaced by a mock that answers every call.
 *
 * @mixin \App\Test\TestSuite\AuthTestCase
 */
trait CmsTestTrait
{
    /**
     * Replace the store's media storage with an in-memory S3 mock (CDN URLs).
     *
     * @return void
     */
    protected function mockMediaStorage(): void
    {
        $this->mockService(TenantStorageFactory::class, function () {
            return new class extends TenantStorageFactory {
                public function __construct()
                {
                }

                public function forTenant(string $tenantUuid): ?TenantStorage
                {
                    $mock = new MockHandler();
                    for ($i = 0; $i < 50; $i++) {
                        $mock->append(fn(CommandInterface $command): Result => new Result([]));
                    }
                    $client = new S3Client([
                        'region' => 'us-east-1',
                        'version' => '2006-03-01',
                        'credentials' => ['key' => 'k', 'secret' => 's'],
                        'handler' => $mock,
                    ]);

                    return new TenantStorage($client, 'store-bucket', $tenantUuid, 'https://cdn.example.test');
                }

                public function imageOrigins(): array
                {
                    return ['https://cdn.example.test'];
                }
            };
        });
    }

    /**
     * Insert a media-library image directly.
     *
     * @param string $store Store.
     * @param string $alt Alt text.
     * @return int Id.
     */
    protected function insertImage(string $store, string $alt = 'A picture'): int
    {
        $pdo = TestTenants::pdo($store);
        $pdo->prepare(
            'INSERT INTO storefront_assets (kind, path, content_type, bytes, width, height, sha256, original_name, alt_text, created)'
            . " VALUES ('image', ?, 'image/png', 100, 800, 600, ?, 'photo.png', ?, ?)",
        )->execute(['storefront/media/image-' . bin2hex(random_bytes(6)) . '.png', str_repeat('a', 64), $alt, gmdate('Y-m-d H:i:s')]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * @param string $store Store.
     * @param string $session Staff session.
     * @param string $title Title.
     * @param array<string, mixed> $extra slug, template.
     * @return array<string, mixed> Page.
     */
    protected function createPage(string $store, string $session, string $title, array $extra = []): array
    {
        $this->call($store, 'post', '/api/v1/admin/pages', ['title' => $title] + $extra, ['STAFFSESSID' => $session]);
        $this->assertResponseCode(201);

        return $this->json()['data'];
    }

    /**
     * Save the draft with the current revision.
     *
     * @param string $store Store.
     * @param string $session Session.
     * @param string $uuid Page.
     * @param array<string, mixed> $changes Changes.
     * @return array<string, mixed> Response body.
     */
    protected function savePage(string $store, string $session, string $uuid, array $changes): array
    {
        $this->call($store, 'get', '/api/v1/admin/pages/' . $uuid, [], ['STAFFSESSID' => $session]);
        $revision = $this->json()['data']['draft']['revision'];
        $this->call($store, 'put', '/api/v1/admin/pages/' . $uuid, $changes + ['revision' => $revision], ['STAFFSESSID' => $session]);

        return $this->json();
    }

    /**
     * @param string $store Store.
     * @param string $session Session.
     * @param string $uuid Page.
     * @param array<string, mixed> $extra go_live_at, note.
     * @return array<string, mixed> Response body.
     */
    protected function publishPage(string $store, string $session, string $uuid, array $extra = []): array
    {
        $this->call($store, 'get', '/api/v1/admin/pages/' . $uuid, [], ['STAFFSESSID' => $session]);
        $revision = $this->json()['data']['draft']['revision'];
        $this->call($store, 'post', '/api/v1/admin/pages/' . $uuid . '/publish', ['revision' => $revision] + $extra, ['STAFFSESSID' => $session]);

        return $this->json();
    }

    /**
     * One section with one column holding the widgets.
     *
     * @param list<array<string, mixed>> $widgets Widgets ({type, settings?}); ids are added.
     * @param array<string, mixed> $section Section extras.
     * @return array<string, mixed>
     */
    protected static function content(array $widgets, array $section = []): array
    {
        $list = [];
        foreach ($widgets as $i => $widget) {
            $list[] = $widget + ['id' => 'w' . $i, 'settings' => []];
        }

        return ['schema' => 1, 'sections' => [$section + ['id' => 's1', 'columns' => [['id' => 'c1', 'widgets' => $list]]]]];
    }

    /**
     * GET an HTML page on a store host.
     *
     * @param string $store Store.
     * @param string $path Path.
     * @param array<string, string> $cookies Cookies.
     * @return string Body.
     */
    protected function html(string $store, string $path, array $cookies = []): string
    {
        $this->_request = [];
        $this->_cookie = [];
        foreach ($cookies as $name => $value) {
            $this->cookie($name, $value);
        }
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('http://' . $this->stores[$store]['host'] . $path);

        return (string)$this->_response->getBody();
    }
}
