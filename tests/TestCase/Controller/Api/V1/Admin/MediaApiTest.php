<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Laminas\Diactoros\UploadedFile;

/**
 * The media library (Phase 06, P6-D3, P6-D11): uploads to the store's S3, alt text, where images
 * are used, and the delete rules.
 */
class MediaApiTest extends AuthTestCase
{
    use CmsTestTrait;

    private const A = TestTenants::ALPHA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $this->mockMediaStorage();
    }

    /**
     * @param string $body File body.
     * @param array<string, string> $data Form fields.
     * @return array<string, mixed>
     */
    private function upload(string $body, array $data = []): array
    {
        $this->_request = [];
        $this->_cookie = [];
        $token = (new CsrfProtectionMiddleware())->createToken();
        $this->cookie('csrfToken', $token);
        $this->cookie('STAFFSESSID', $this->owner);
        $path = TMP . 'upload-' . bin2hex(random_bytes(4));
        file_put_contents($path, $body);
        $this->configRequest([
            'headers' => ['Accept' => 'application/json', 'X-CSRF-Token' => $token],
            'files' => ['file' => new UploadedFile($path, strlen($body), UPLOAD_ERR_OK, 'beach.png', 'image/png')],
        ]);
        $this->post('http://' . $this->stores[self::A]['host'] . '/api/v1/admin/media', $data);
        if (is_file($path)) {
            unlink($path);
        }

        return json_decode((string)$this->_response->getBody(), true) ?? [];
    }

    private static function png(): string
    {
        $image = imagecreatetruecolor(120, 80);
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    public function testUploadDescribeAndList(): void
    {
        $body = $this->upload(self::png(), ['alt_text' => 'A sunny beach']);
        $this->assertResponseCode(201);
        $image = $body['data'];
        $this->assertSame('image', $image['kind']);
        $this->assertSame('A sunny beach', $image['alt_text']);
        $this->assertSame(120, $image['width']);
        $this->assertStringStartsWith('https://cdn.example.test/', (string)$image['url']);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM storefront_assets WHERE path LIKE 'storefront/media/image-%'"));

        $this->call(self::A, 'patch', '/api/v1/admin/media/' . $image['id'], ['alt_text' => 'Beach at sunset', 'title' => 'Hero photo'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame('Beach at sunset', $this->json()['data']['alt_text']);
        $this->call(self::A, 'patch', '/api/v1/admin/media/' . $image['id'], ['alt_text' => str_repeat('x', 300)], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);

        $this->call(self::A, 'get', '/api/v1/admin/media?search=sunset', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame([$image['id']], array_column($this->json()['data'], 'id'));
        $this->assertTrue($this->json()['meta']['storage_ready']);
        // The design screen still lists only logos and favicons.
        $this->call(self::A, 'get', '/api/v1/admin/design/assets', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame([], $this->json()['data']);
        // Only images can be uploaded here.
        $this->upload('<?php echo 1; ?>');
        $this->assertResponseCode(422);
    }

    public function testDeleteRulesFollowWhereTheImageIsUsed(): void
    {
        $id = $this->insertImage(self::A, 'Team photo');
        $uuid = $this->createPage(self::A, $this->owner, 'Team')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'image', 'settings' => ['image' => $id]]])]);

        // Used by a draft.
        $this->call(self::A, 'get', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame([['type' => 'page', 'label' => 'Team', 'page' => $uuid, 'where' => 'draft', 'version' => null]], $this->json()['data']['used_in']);
        $this->call(self::A, 'delete', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame('in_use', $this->json()['error']['details']['reason']);

        // Live version uses it, the draft no longer does: still blocked.
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'spacer']])]);
        $this->call(self::A, 'delete', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame('in_use', $this->json()['error']['details']['reason']);
        $this->assertSame('live', $this->json()['error']['details']['used_in'][0]['where']);

        // Only an old version uses it: deletable after confirming.
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->call(self::A, 'delete', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame('old_versions', $this->json()['error']['details']['reason']);
        $this->call(self::A, 'delete', '/api/v1/admin/media/' . $id . '?confirm=old_versions', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM media_usages WHERE media_id = ' . $id));

        // Rolling back to the version that used it shows the page without it.
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/versions/1/rollback", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $this->html(self::A, '/pages/team');
        $this->assertResponseOk();
    }

    public function testImagesRenderWithTheirAltText(): void
    {
        $id = $this->insertImage(self::A, 'Our <shop> front');
        $uuid = $this->createPage(self::A, $this->owner, 'Visit')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, [
            'featured_media_id' => $id,
            'content' => self::content([['type' => 'image', 'settings' => ['image' => $id]]]),
        ]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $html = $this->html(self::A, '/pages/visit');
        $this->assertMatchesRegularExpression('#<img src="https://cdn\.example\.test/[^"]+" alt="Our &lt;shop&gt; front" width="800" height="600" loading="lazy"#', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://cdn.example.test/', $html);
        $this->assertStringContainsString('img-src \'self\' data: https://cdn.example.test', (string)$this->_response->getHeaderLine('Content-Security-Policy'));
    }

    public function testPermissions(): void
    {
        $this->ensureRole(self::A, 'viewer', ['account.self', 'media.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'viewer');
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $id = $this->insertImage(self::A);
        $this->call(self::A, 'get', '/api/v1/admin/media', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();
        $this->call(self::A, 'patch', '/api/v1/admin/media/' . $id, ['alt_text' => 'x'], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'delete', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);
        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(TestTenants::BETA, 'owner@beta.test');
        $this->call(TestTenants::BETA, 'get', '/api/v1/admin/media/' . $id, [], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(404);
    }

    private const B = TestTenants::BETA;
}
