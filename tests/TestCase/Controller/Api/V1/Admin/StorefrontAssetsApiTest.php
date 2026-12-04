<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Storage\TenantStorage;
use App\Storage\TenantStorageFactory;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Laminas\Diactoros\UploadedFile;

/**
 * Logo / favicon uploads (Phase 05, P5-D4): content-checked images only, inside the store's
 * folder, limited by the store's media settings, protected while in use.
 */
class StorefrontAssetsApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;
    private const B = TestTenants::BETA;

    private string $owner;

    /**
     * @var list<array{name: string, key: string, type: ?string}>
     */
    private array $s3 = [];

    private bool $bucket = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $seen = &$this->s3;
        $bucket = &$this->bucket;
        $this->mockService(TenantStorageFactory::class, function () use (&$seen, &$bucket) {
            return new class ($seen, $bucket) extends TenantStorageFactory {
                /**
                 * @param list<array<string, mixed>> $seen
                 */
                public function __construct(private array &$seen, private bool &$bucket)
                {
                }

                public function forTenant(string $tenantUuid): ?TenantStorage
                {
                    if (!$this->bucket) {
                        return null;
                    }
                    $mock = new MockHandler();
                    for ($i = 0; $i < 20; $i++) {
                        $mock->append(function (CommandInterface $command): Result {
                            $this->seen[] = [
                                'name' => $command->getName(),
                                'key' => (string)$command['Key'],
                                'type' => $command['ContentType'] ?? null,
                            ];

                            return new Result([]);
                        });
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
                    return $this->bucket ? ['https://cdn.example.test'] : [];
                }
            };
        });
    }

    /**
     * @param string $store Store.
     * @param string $kind logo|favicon
     * @param string $body File content.
     * @param string $name Client file name.
     * @param string $type Client content type (never trusted).
     * @param string|null $session Session.
     * @return array<string, mixed>
     */
    private function upload(string $store, string $kind, string $body, string $name, string $type = 'image/png', ?string $session = null): array
    {
        $this->_request = [];
        $this->_cookie = [];
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->cookie('STAFFSESSID', $session ?? $this->owner);
        $path = TMP . 'upload-' . bin2hex(random_bytes(4));
        file_put_contents($path, $body);
        $this->configRequest([
            'headers' => ['Accept' => 'application/json', 'X-CSRF-Token' => $token],
            'files' => ['file' => new UploadedFile($path, strlen($body), UPLOAD_ERR_OK, $name, $type)],
        ]);
        $this->post('http://' . $this->stores[$store]['host'] . '/api/v1/admin/design/assets', ['kind' => $kind]);
        if (is_file($path)) {
            unlink($path);
        }

        return json_decode((string)$this->_response->getBody(), true) ?? [];
    }

    private static function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    public function testUploadAndUseALogo(): void
    {
        $body = $this->upload(self::A, 'logo', self::png(300, 80), 'my logo.png');
        $this->assertResponseCode(201);
        $asset = $body['data'];
        $this->assertSame('logo', $asset['kind']);
        $this->assertSame([300, 80], [$asset['width'], $asset['height']]);
        $this->assertSame('image/png', $asset['content_type']);
        $this->assertSame('my logo.png', $asset['original_name']);
        $uuid = $this->stores[self::A]['uuid'];
        $this->assertMatchesRegularExpression('#^https://cdn\.example\.test/' . preg_quote($uuid, '#') . '/storefront/assets/logo-[0-9a-f]{24}\.png$#', $asset['url']);
        $put = array_values(array_filter($this->s3, fn(array $c): bool => $c['name'] === 'PutObject'));
        $this->assertCount(1, $put);
        $this->assertStringStartsWith($uuid . '/storefront/assets/', $put[0]['key']);
        $this->assertSame('image/png', $put[0]['type']);
        $row = $this->rows(self::A, 'SELECT path FROM storefront_assets')[0];
        $this->assertStringStartsWith('storefront/assets/', $row['path'], 'stored relative to the store folder');

        // Use it as the logo, publish: the storefront shows it; it can't be deleted while in use.
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', ['revision' => $this->json()['data']['revision'], 'layout_settings' => ['brand' => ['logo' => $asset['id']]]], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        // A logo can't be used as a favicon.
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', ['revision' => 1, 'layout_settings' => ['brand' => ['favicon' => $asset['id']]]], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => 1], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);

        $this->_request = [];
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('http://' . $this->stores[self::A]['host'] . '/');
        $this->assertResponseContains('<img src="' . h($asset['url']) . '"');
        $this->assertHeaderContains('Content-Security-Policy', "img-src 'self' data: https://cdn.example.test");

        $this->call(self::A, 'get', '/api/v1/admin/design/assets', [], ['STAFFSESSID' => $this->owner]);
        $this->assertTrue($this->json()['data'][0]['in_use']);
        $this->call(self::A, 'delete', '/api/v1/admin/design/assets/' . $asset['id'], [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
    }

    public function testDeleteAnUnusedImage(): void
    {
        $id = $this->upload(self::A, 'logo', self::png(100, 40), 'a.png')['data']['id'];
        $this->call(self::A, 'delete', '/api/v1/admin/design/assets/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM storefront_assets'));
        $this->assertContains('DeleteObject', array_column($this->s3, 'name'));
    }

    public function testOnlyRealImagesAreAccepted(): void
    {
        $cases = [
            'php disguised as png' => ["<?php echo 'x'; ?>", 'shell.png', 'image/png'],
            'html disguised as png' => ['<html><script>alert(1)</script></html>', 'page.png', 'image/png'],
            'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg', 'image/svg+xml'],
            'empty' => ['', 'empty.png', 'image/png'],
        ];
        foreach ($cases as $label => [$content, $name, $type]) {
            $body = $this->upload(self::A, 'logo', $content, $name, $type);
            $this->assertResponseCode(422, $label);
            $this->assertArrayHasKey('file', $body['error']['details']['fields'], $label);
        }
        $this->assertSame([], array_filter($this->s3, fn(array $c): bool => $c['name'] === 'PutObject'));

        $this->upload(self::A, 'banner', self::png(10, 10), 'a.png');
        $this->assertResponseCode(422);
    }

    public function testFaviconRules(): void
    {
        $this->upload(self::A, 'favicon', self::png(64, 32), 'fav.png');
        $this->assertResponseCode(422);
        $this->upload(self::A, 'favicon', self::png(16, 16), 'fav.png');
        $this->assertResponseCode(422);
        $this->upload(self::A, 'favicon', self::png(64, 64), 'fav.png');
        $this->assertResponseCode(201);
    }

    public function testStoreMediaSettingsLimitUploads(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/storage', ['settings' => ['max_upload_mb' => 1, 'allowed_types' => ['jpg']]], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $body = $this->upload(self::A, 'logo', self::png(50, 50), 'a.png');
        $this->assertResponseCode(422);
        $this->assertStringContainsString('not allowed', $body['error']['details']['fields']['file'][0]);

        $this->call(self::A, 'put', '/api/v1/admin/integrations/storage', ['settings' => ['allowed_types' => ['png']]], ['STAFFSESSID' => $this->owner]);
        $big = self::png(50, 50) . str_repeat("\0", 1024 * 1024 + 10);
        $body = $this->upload(self::A, 'logo', $big, 'big.png');
        $this->assertResponseCode(422);
        $this->assertStringContainsString('larger than 1 MB', $body['error']['details']['fields']['file'][0]);
    }

    public function testUploadsWaitForTheStoresMediaStorage(): void
    {
        $this->bucket = false;
        $body = $this->upload(self::A, 'logo', self::png(50, 50), 'a.png');
        $this->assertResponseCode(409);
        $this->assertSame('MEDIA_STORAGE_NOT_CONFIGURED', $body['error']['code']);
        $this->assertStringContainsString('Set up media storage first', $body['error']['message']);
        $this->assertSame('/settings/integrations/storage', $body['error']['details']['setup']);
        $this->call(self::A, 'get', '/api/v1/admin/design/assets', [], ['STAFFSESSID' => $this->owner]);
        $this->assertFalse($this->json()['meta']['storage_ready']);
    }

    public function testPermissionsAndIsolation(): void
    {
        $this->ensureRole(self::A, 'design_viewer', ['account.self', 'design.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'design_viewer');
        $this->upload(self::A, 'logo', self::png(50, 50), 'a.png', 'image/png', $this->loginStaff(self::A, 'viewer@alpha.test'));
        $this->assertResponseCode(403);

        $id = $this->upload(self::A, 'logo', self::png(50, 50), 'a.png')['data']['id'];
        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(self::B, 'owner@beta.test');
        $this->call(self::B, 'get', '/api/v1/admin/design/assets', [], ['STAFFSESSID' => $beta]);
        $this->assertSame([], $this->json()['data']);
        $this->call(self::B, 'delete', '/api/v1/admin/design/assets/' . $id, [], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(404);
        // Beta can't reference Alpha's image either.
        $this->call(self::B, 'put', '/api/v1/admin/design/draft', ['revision' => 0, 'layout_settings' => ['brand' => ['logo' => $id]]], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(422);
    }
}
