<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;

/**
 * CMS pages (Phase 06): create → save → preview → publish, only published versions public,
 * revisions and rollback, scheduling, archive and redirects, home page, permissions and store
 * isolation.
 */
class PagesApiTest extends AuthTestCase
{
    use CmsTestTrait;

    private const A = TestTenants::ALPHA;
    private const B = TestTenants::BETA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    public function testCreatePreviewSaveAndPublishAPage(): void
    {
        $page = $this->createPage(self::A, $this->owner, 'About us');
        $this->assertSame('about-us', $page['slug']);
        $this->assertSame('draft', $page['state']);
        $this->assertSame('/pages/about-us', $page['url']);
        $uuid = $page['uuid'];

        $saved = $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([
            ['type' => 'heading', 'settings' => ['text' => 'Our story']],
            ['type' => 'rich_text', 'settings' => ['content' => '<p>Since 2010<script>alert(1)</script></p>']],
        ])]);
        $this->assertResponseOk();
        $this->assertSame(1, $saved['data']['draft']['revision']);
        $this->assertSame('<p>Since 2010</p>', $saved['data']['draft']['content']['sections'][0]['columns'][0]['widgets'][1]['settings']['content']);

        // Not public until published.
        $this->html(self::A, '/pages/about-us');
        $this->assertResponseCode(404);
        // Staff preview of the draft.
        $html = $this->html(self::A, '/__pages/preview/' . $uuid, ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertStringContainsString('Our story', $html);
        $this->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringContainsString('Preview of the draft', $html);

        $published = $this->publishPage(self::A, $this->owner, $uuid, ['note' => 'First']);
        $this->assertResponseCode(201);
        $this->assertSame('published', $published['data']['state']);
        $this->assertSame(1, $published['data']['live']['version']);
        $html = $this->html(self::A, '/pages/about-us');
        $this->assertResponseOk();
        $this->assertStringContainsString('<h1 class="sf-page-title">About us</h1>', $html);
        $this->assertStringContainsString('Our story', $html);
        $this->assertStringContainsString('<p>Since 2010</p>', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringContainsString('<title>About us | ', $html);

        // Later draft changes stay private until published again.
        $changed = $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([
            ['type' => 'heading', 'settings' => ['text' => 'Draft heading']],
        ])]);
        $this->assertSame('changes', $changed['data']['state']);
        $this->assertTrue($changed['data']['has_changes']);
        $html = $this->html(self::A, '/pages/about-us');
        $this->assertStringContainsString('Our story', $html);
        $this->assertStringNotContainsString('Draft heading', $html);
        // Anyone else asking for a preview is refused.
        $this->html(self::A, '/__pages/preview/' . $uuid);
        $this->assertResponseCode(401);
    }

    public function testValidationErrorsNameTheWidget(): void
    {
        $page = $this->createPage(self::A, $this->owner, 'Bad page');
        $body = $this->savePage(self::A, $this->owner, $page['uuid'], [
            'title' => '',
            'slug' => 'Not A Slug',
            'template' => 'php',
            'content' => self::content([
                ['type' => 'button', 'settings' => ['link' => ['kind' => 'url', 'url' => 'javascript:alert(1)']]],
                ['type' => 'heading', 'settings' => ['color' => '#ff0000']],
                ['type' => 'custom_html', 'settings' => ['html' => '<script>']],
            ]),
        ]);
        $this->assertResponseCode(422);
        $fields = array_keys($body['error']['details']['fields']);
        sort($fields);
        $this->assertSame([
            'content.sections.0.columns.0.widgets.0.settings.link',
            'content.sections.0.columns.0.widgets.1.settings.color',
            'content.sections.0.columns.0.widgets.2.type',
            'slug',
            'template',
            'title',
        ], $fields);
        // Nothing was saved.
        $this->call(self::A, 'get', '/api/v1/admin/pages/' . $page['uuid'], [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(0, $this->json()['data']['draft']['revision']);
    }

    public function testStaleRevisionsAreRefused(): void
    {
        $page = $this->createPage(self::A, $this->owner, 'Shared page');
        $this->call(self::A, 'put', '/api/v1/admin/pages/' . $page['uuid'], ['revision' => 0, 'title' => 'One'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->call(self::A, 'put', '/api/v1/admin/pages/' . $page['uuid'], ['revision' => 0, 'title' => 'Two'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame('stale_revision', $this->json()['error']['details']['reason']);
        $this->call(self::A, 'post', '/api/v1/admin/pages/' . $page['uuid'] . '/publish', ['revision' => 0], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
    }

    public function testVersionsRollbackAndLoadIntoTheEditor(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Offers')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'heading', 'settings' => ['text' => 'Version one']]])]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'heading', 'settings' => ['text' => 'Version two']]])]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->assertStringContainsString('Version two', $this->html(self::A, '/pages/offers'));

        // Load v1 into the editor: the live page doesn't change.
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/versions/1/load", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame('Version one', $this->json()['data']['draft']['content']['sections'][0]['columns'][0]['widgets'][0]['settings']['text']);
        $this->assertStringContainsString('Version two', $this->html(self::A, '/pages/offers'));

        // Roll back: v3 = copy of v1, live.
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/versions/1/rollback", ['note' => 'Back'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $this->assertSame(3, $this->json()['data']['live']['version']);
        $this->assertStringContainsString('Version one', $this->html(self::A, '/pages/offers'));

        $this->call(self::A, 'get', "/api/v1/admin/pages/{$uuid}/versions", [], ['STAFFSESSID' => $this->owner]);
        $versions = $this->json()['data'];
        $this->assertSame([3, 2, 1], array_column($versions, 'version'));
        $this->assertSame(['live', 'old', 'old'], array_column($versions, 'state'));
        $this->assertSame('rollback', $versions[0]['source']);
        $this->assertSame(1, $versions[0]['rolled_back_from']);
        $this->assertSame('Owner', $versions[0]['published_by_name']);
        // Audit trail.
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'page.rolled_back'"));
    }

    public function testScheduledPublishingGoesLiveOnTimeWithoutACron(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Sale')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'heading', 'settings' => ['text' => 'Big sale']]])]);
        $when = gmdate('Y-m-d\TH:i:s\Z', time() + 3600);
        $body = $this->publishPage(self::A, $this->owner, $uuid, ['go_live_at' => $when]);
        $this->assertResponseCode(201);
        $this->assertSame('scheduled', $body['data']['state']);
        $this->assertCount(1, $body['data']['scheduled']);
        $this->html(self::A, '/pages/sale');
        $this->assertResponseCode(404);

        $this->travel(3700);
        $this->assertStringContainsString('Big sale', $this->html(self::A, '/pages/sale'));
        $this->assertResponseOk();

        // Past or far-future times are refused (a new session: the old one expired while travelling).
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
        foreach ([gmdate('Y-m-d\TH:i:s\Z', time() - 60), '2099-01-01T00:00:00Z', 'next week'] as $bad) {
            $this->publishPage(self::A, $this->owner, $uuid, ['go_live_at' => $bad]);
            $this->assertResponseCode(422);
        }
    }

    public function testAScheduledVersionCanBeCancelled(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Launch')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid, ['go_live_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 600)]);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/versions/1/cancel", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame('draft', $this->json()['data']['state']);
        $this->travel(700);
        $this->html(self::A, '/pages/launch');
        $this->assertResponseCode(404);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/versions/1/cancel", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
    }

    public function testChangingTheAddressRedirectsTheOldOne(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Shipping')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->savePage(self::A, $this->owner, $uuid, ['slug' => 'delivery']);
        // The old address keeps working until the move is published.
        $this->html(self::A, '/pages/shipping');
        $this->assertResponseOk();
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->html(self::A, '/pages/shipping');
        $this->assertResponseCode(301);
        $this->assertHeader('Location', '/pages/delivery');
        $this->html(self::A, '/pages/delivery');
        $this->assertResponseOk();
        // Moving again: no chain.
        $this->savePage(self::A, $this->owner, $uuid, ['slug' => 'delivery-info']);
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->html(self::A, '/pages/shipping');
        $this->assertHeader('Location', '/pages/delivery-info');
        $this->call(self::A, 'get', '/api/v1/admin/redirects', [], ['STAFFSESSID' => $this->owner]);
        $redirects = array_column($this->json()['data'], 'to_path', 'from_path');
        $this->assertSame(['/pages/delivery' => '/pages/delivery-info', '/pages/shipping' => '/pages/delivery-info'], $redirects);
    }

    public function testArchiveRestoreAndUnpublish(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Old promo')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/archive", ['action' => 'gone'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertSame('archived', $this->json()['data']['state']);
        $this->html(self::A, '/pages/old-promo');
        $this->assertResponseCode(410);
        // Archived pages can't be edited.
        $this->call(self::A, 'put', "/api/v1/admin/pages/{$uuid}", ['revision' => 0, 'title' => 'x'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);

        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/restore", [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('draft', $this->json()['data']['state'], 'restored as an unpublished draft');
        $this->html(self::A, '/pages/old-promo');
        $this->assertResponseCode(404);

        $this->publishPage(self::A, $this->owner, $uuid);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/archive", ['action' => 'redirect', 'to' => '/pages/new-promo'], ['STAFFSESSID' => $this->owner]);
        $this->html(self::A, '/pages/old-promo');
        $this->assertResponseCode(301);
        $this->assertHeader('Location', '/pages/new-promo');
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/archive", ['action' => 'redirect', 'to' => 'javascript:x'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);

        $other = $this->createPage(self::A, $this->owner, 'Temporary')['uuid'];
        $this->publishPage(self::A, $this->owner, $other);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$other}/unpublish", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->html(self::A, '/pages/temporary');
        $this->assertResponseCode(404);
    }

    public function testDuplicateGetsAFreeAddressAndNewIds(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Team')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([['type' => 'spacer']])]);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$uuid}/duplicate", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $copy = $this->json()['data'];
        $this->assertSame('Copy of Team', $copy['title']);
        $this->assertSame('team-copy', $copy['slug']);
        $this->assertNotSame('w0', $copy['draft']['content']['sections'][0]['columns'][0]['widgets'][0]['id']);
        $this->createPage(self::A, $this->owner, 'Team');
        $this->assertSame('team-2', $this->json()['data']['slug']);
        $this->call(self::A, 'post', '/api/v1/admin/pages', ['title' => 'X', 'slug' => 'team'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
    }

    public function testTheHomePageReplacesTheLayoutHomeOnceItIsPublished(): void
    {
        $this->html(self::A, '/');
        $layoutHome = (string)$this->_response->getBody();
        $this->assertStringContainsString('class="sf-hero', $layoutHome);

        $this->call(self::A, 'get', '/api/v1/admin/pages/home', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $home = $this->json()['data'];
        $this->assertTrue($home['is_home']);
        $this->assertNull($home['slug']);
        $this->assertSame('/', $home['url']);
        $types = array_map(
            fn(array $s): string => $s['columns'][0]['widgets'][0]['type'],
            $home['draft']['content']['sections'],
        );
        $this->assertSame(['hero', 'product_highlights'], $types, 'seeded from the layout home');
        $this->assertSame('Welcome to our store', $home['draft']['content']['sections'][0]['columns'][0]['widgets'][0]['settings']['slides'][0]['heading']);

        $this->savePage(self::A, $this->owner, $home['uuid'], ['content' => self::content([['type' => 'heading', 'settings' => ['text' => 'Built home']]])]);
        $this->assertStringNotContainsString('Built home', $this->html(self::A, '/'), 'not before publishing');
        $this->publishPage(self::A, $this->owner, $home['uuid']);
        $this->assertStringContainsString('Built home', $this->html(self::A, '/'));

        // The home page has no address and can't be archived.
        $this->savePage(self::A, $this->owner, $home['uuid'], ['slug' => 'home']);
        $this->assertResponseCode(422);
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$home['uuid']}/archive", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);

        // Unpublishing returns / to the layout's home page.
        $this->call(self::A, 'post', "/api/v1/admin/pages/{$home['uuid']}/unpublish", [], ['STAFFSESSID' => $this->owner]);
        $this->assertStringNotContainsString('Built home', $this->html(self::A, '/'));
        $this->assertStringContainsString('class="sf-hero', (string)$this->_response->getBody());

        // The same home page is returned on the next visit.
        $this->call(self::A, 'get', '/api/v1/admin/pages/home', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame($home['uuid'], $this->json()['data']['uuid']);
    }

    public function testListFiltersByStateAndSearch(): void
    {
        $a = $this->createPage(self::A, $this->owner, 'Alpha page')['uuid'];
        $this->createPage(self::A, $this->owner, 'Beta page');
        $this->publishPage(self::A, $this->owner, $a);
        $this->call(self::A, 'get', '/api/v1/admin/pages?state=published', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(['Alpha page'], array_column($this->json()['data'], 'title'));
        $this->call(self::A, 'get', '/api/v1/admin/pages?search=beta', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(['Beta page'], array_column($this->json()['data'], 'title'));
        $this->assertSame(1, $this->json()['meta']['pagination']['total']);
    }

    public function testPermissions(): void
    {
        $this->ensureRole(self::A, 'editor', ['account.self', 'pages.view', 'pages.manage']);
        $this->createStaff(self::A, 'editor@alpha.test', 'editor');
        $editor = $this->loginStaff(self::A, 'editor@alpha.test');
        $this->ensureRole(self::A, 'viewer', ['account.self', 'pages.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'viewer');
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $this->ensureRole(self::A, 'clerk', ['account.self']);
        $this->createStaff(self::A, 'clerk@alpha.test', 'clerk');
        $clerk = $this->loginStaff(self::A, 'clerk@alpha.test');

        $uuid = $this->createPage(self::A, $editor, 'Editor page')['uuid'];
        $this->publishPage(self::A, $editor, $uuid);
        $this->assertResponseCode(403, 'editing is not publishing');

        $this->call(self::A, 'get', '/api/v1/admin/pages', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();
        $this->call(self::A, 'post', '/api/v1/admin/pages', ['title' => 'No'], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'get', '/api/v1/admin/pages/home', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(404, 'viewers cannot create the home page');
        $this->html(self::A, '/__pages/preview/' . $uuid, ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();

        $this->call(self::A, 'get', '/api/v1/admin/pages', [], ['STAFFSESSID' => $clerk]);
        $this->assertResponseCode(403);
        $this->html(self::A, '/__pages/preview/' . $uuid, ['STAFFSESSID' => $clerk]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'get', '/api/v1/admin/widgets', [], ['STAFFSESSID' => $clerk]);
        $this->assertResponseCode(403);
    }

    public function testStoresAreIsolated(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Private alpha')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(self::B, 'owner@beta.test');

        $this->call(self::B, 'get', '/api/v1/admin/pages/' . $uuid, [], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(404);
        $this->call(self::B, 'get', '/api/v1/admin/pages', [], ['STAFFSESSID' => $beta]);
        $this->assertSame([], $this->json()['data']);
        $this->html(self::B, '/pages/private-alpha');
        $this->assertResponseCode(404);
        // Alpha's session means nothing on Beta.
        $this->call(self::B, 'get', '/api/v1/admin/pages', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(401);
        // The same address in both stores is fine.
        $this->assertSame('private-alpha', $this->createPage(self::B, $beta, 'Private alpha')['slug']);
    }

    public function testWidgetsLibraryForTheBuilder(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/widgets', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $data = $this->json()['data'];
        $this->assertCount(26, $data['widgets']);
        $byType = array_column($data['widgets'], null, 'type');
        $this->assertTrue($byType['heading']['available']);
        $this->assertFalse($byType['product_grid']['available']);
        $this->assertSame('products', $byType['product_grid']['requires']);
        $this->assertArrayHasKey('landing', $data['templates']);
        $this->assertArrayHasKey('background', $data['section_fields']);
        $this->assertContains('primary', array_column($data['colors'], 'name'));
        $this->assertSame(400, $data['limits']['widgets']);
    }
}
