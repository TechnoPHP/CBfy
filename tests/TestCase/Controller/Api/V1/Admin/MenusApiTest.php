<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;

/**
 * Storefront menus (Phase 06, CR-03): a main menu of any depth with the "Product categories"
 * item, a two-level footer menu, the mega menu and phone drill-down on the storefront, the
 * automatic fallback, permissions and isolation.
 */
class MenusApiTest extends AuthTestCase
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

    /**
     * @param string $label Label.
     * @param array<string, mixed> $link Link.
     * @param list<array<string, mixed>> $children Children.
     * @return array<string, mixed>
     */
    private static function item(string $label, array $link, array $children = []): array
    {
        return ['label' => $label, 'link' => $link, 'new_tab' => false, 'children' => $children];
    }

    public function testAMainMenuOfAnyDepthShowsAsAMegaMenuAndADrillDown(): void
    {
        $live = $this->createPage(self::A, $this->owner, 'Live page')['uuid'];
        $this->publishPage(self::A, $this->owner, $live);
        $draftOnly = $this->createPage(self::A, $this->owner, 'Draft page')['uuid'];

        // Six levels deep.
        $deep = self::item('Level 6', ['kind' => 'url', 'url' => '/pages/l6']);
        foreach ([5, 4, 3, 2] as $level) {
            $deep = self::item("Level {$level}", ['kind' => 'url', 'url' => "/pages/l{$level}"], [$deep]);
        }
        $items = [
            self::item('', ['kind' => 'source', 'source' => 'categories']),
            self::item('Shop', ['kind' => 'home'], [$deep, self::item('Hidden draft', ['kind' => 'page', 'page' => $draftOnly])]),
            self::item('About', ['kind' => 'page', 'page' => $live]),
            self::item('Blog', ['kind' => 'url', 'url' => 'https://blog.example.com']),
        ];
        $this->call(self::A, 'put', '/api/v1/admin/menus/header', ['items' => $items], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $saved = $this->json()['data'];
        $this->assertTrue($saved['saved']);
        $this->assertSame('Product categories', $saved['items'][0]['label']);
        $this->assertSame('Level 6', $saved['items'][1]['children'][0]['children'][0]['children'][0]['children'][0]['children'][0]['label']);

        $html = $this->html(self::A, '/');
        $this->assertResponseOk();
        $this->assertStringContainsString('class="sf-mega-toggle"', $html);
        $this->assertStringContainsString('<a class="sf-mega-heading" href="/pages/l2">Level 2</a>', $html);
        $this->assertStringContainsString('href="/pages/l6">Level 6</a>', $html, 'deep levels are listed');
        $this->assertStringContainsString('href="/pages/live-page"', $html);
        $this->assertStringNotContainsString('Hidden draft', $html, 'links to unpublished pages are hidden');
        $this->assertStringNotContainsString('Sample: Women', $html, 'no categories yet: nothing public');
        $this->assertStringContainsString('data-sf-drill', $html);
        $this->assertStringContainsString('class="sf-drill-next"', $html);

        // Staff previews show sample categories so the mega menu can be judged before Phase 07.
        $preview = $this->html(self::A, '/?preview=draft', ['STAFFSESSID' => $this->owner]);
        $this->assertStringContainsString('Sample: Women', $preview);
        $this->assertStringContainsString('Formal', $preview, 'sample categories are three+ levels deep');

        // Publishing the draft page makes its menu link appear (menu cache cleared).
        $this->publishPage(self::A, $this->owner, $draftOnly);
        $this->assertStringContainsString('Hidden draft', $this->html(self::A, '/'));
    }

    public function testFooterMenuHasTwoLevels(): void
    {
        $three = [self::item('A', ['kind' => 'home'], [self::item('B', ['kind' => 'home'], [self::item('C', ['kind' => 'home'])])])];
        $this->call(self::A, 'put', '/api/v1/admin/menus/footer', ['items' => $three], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertArrayHasKey('items.0.children.0.children', $this->json()['error']['details']['fields']);

        $two = [
            self::item('Help', ['kind' => 'url', 'url' => '/pages/help'], [self::item('Returns', ['kind' => 'url', 'url' => '/pages/returns'])]),
            self::item('Contact', ['kind' => 'url', 'url' => 'mailto:hello@alpha.test']),
        ];
        $this->call(self::A, 'put', '/api/v1/admin/menus/footer', ['items' => $two], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $html = $this->html(self::A, '/');
        $this->assertStringContainsString('aria-label="Footer"', $html);
        $this->assertStringContainsString('href="/pages/returns">Returns</a>', $html);
        $this->assertStringContainsString('href="mailto:hello@alpha.test">Contact</a>', $html);
    }

    public function testInvalidMenusAreRefused(): void
    {
        $cases = [
            [self::item('', ['kind' => 'home'])],
            [self::item('X', ['kind' => 'url', 'url' => 'javascript:alert(1)'])],
            [self::item('X', ['kind' => 'page', 'page' => '00000000-0000-0000-0000-000000000000'])],
            [self::item('X', ['kind' => 'source', 'source' => 'products'])],
            [self::item('', ['kind' => 'source', 'source' => 'categories']), self::item('', ['kind' => 'source', 'source' => 'categories'])],
            [self::item('X', ['kind' => 'iframe'])],
            'not a list',
        ];
        foreach ($cases as $i => $items) {
            $this->call(self::A, 'put', '/api/v1/admin/menus/header', ['items' => $items], ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(422, "case {$i}");
        }
        $this->call(self::A, 'put', '/api/v1/admin/menus/sidebar', ['items' => []], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
    }

    public function testWithoutASavedMenuTheAutomaticNavigationIsShown(): void
    {
        $html = $this->html(self::A, '/');
        $this->assertStringContainsString('href="/" aria-current="page">Home</a>', $html);

        $this->call(self::A, 'put', '/api/v1/admin/menus/header', ['items' => [self::item('Only this', ['kind' => 'url', 'url' => '/pages/x'])]], ['STAFFSESSID' => $this->owner]);
        $html = $this->html(self::A, '/');
        $this->assertStringContainsString('Only this', $html);
        $this->assertStringNotContainsString('>Home</a>', $html);

        $this->call(self::A, 'delete', '/api/v1/admin/menus/header', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertFalse($this->json()['data']['saved']);
        $html = $this->html(self::A, '/');
        $this->assertStringContainsString('>Home</a>', $html);
        $this->assertStringNotContainsString('Only this', $html);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'menu.reset'"));
    }

    public function testEditorDataAndPermissions(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/menus', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $data = $this->json()['data'];
        $this->assertSame(['header', 'footer'], array_keys($data['menus']));
        $this->assertNull($data['menus']['header']['max_depth']);
        $this->assertSame(2, $data['menus']['footer']['max_depth']);
        $this->assertSame('categories', $data['sources'][0]['code']);
        $this->assertFalse($data['sources'][0]['available']);

        $this->ensureRole(self::A, 'viewer', ['account.self', 'pages.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'viewer');
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $this->call(self::A, 'get', '/api/v1/admin/menus', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();
        $this->call(self::A, 'put', '/api/v1/admin/menus/header', ['items' => []], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);

        // Store B is untouched by A's menu.
        $this->call(self::A, 'put', '/api/v1/admin/menus/header', ['items' => [self::item('Alpha only', ['kind' => 'home'])]], ['STAFFSESSID' => $this->owner]);
        $this->assertStringNotContainsString('Alpha only', $this->html(self::B, '/'));
    }
}
