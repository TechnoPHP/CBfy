<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Storefront;

use App\Cms\Widgets\WidgetRegistry;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;

/**
 * CMS pages on the storefront (Phase 06): every widget renders in every layout × theme, product
 * widgets only as previews until Phase 07, page templates, visibility per device, safe links,
 * and the CSP for videos.
 */
class CmsPagesTest extends AuthTestCase
{
    use CmsTestTrait;

    private const A = TestTenants::ALPHA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    /**
     * @param array<string, mixed> $changes Design draft changes.
     * @return void
     */
    private function publishDesign(array $changes): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $revision = $this->json()['data']['revision'];
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', $changes + ['revision' => $revision], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => $this->json()['data']['revision']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
    }

    public function testEveryWidgetRendersInEveryLayoutAndTheme(): void
    {
        $types = array_keys((new WidgetRegistry())->all());
        $widgets = array_map(fn(string $type): array => ['type' => $type], $types);
        $uuid = $this->createPage(self::A, $this->owner, 'Everything')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content($widgets)]);
        $this->assertResponseOk();
        $this->publishPage(self::A, $this->owner, $uuid);

        foreach (['classic', 'minimal'] as $layout) {
            foreach (['daylight', 'midnight', 'terracotta', 'meadow'] as $theme) {
                $this->publishDesign(['layout_code' => $layout, 'theme' => ['source' => 'platform', 'ref' => $theme]]);
                $public = $this->html(self::A, '/pages/everything');
                $this->assertResponseOk("{$layout} × {$theme}");
                $this->assertStringContainsString('class="sf-' . $layout, $public);
                foreach (['heading', 'rich_text', 'hero', 'faq', 'contact_form', 'newsletter', 'call_to_action'] as $type) {
                    $this->assertStringContainsString('sf-w-' . $type, $public, "{$type} in {$layout} × {$theme}");
                }
                // No products yet: nothing public for product / category / review widgets (P6-D10).
                foreach (['product_grid', 'product_highlights', 'product_carousel', 'category_grid', 'category_carousel', 'reviews'] as $type) {
                    $this->assertStringNotContainsString('sf-w-' . $type, $public, $type);
                }
                $this->assertStringNotContainsString('Sample', $public);

                $preview = $this->html(self::A, '/__pages/preview/' . $uuid, ['STAFFSESSID' => $this->owner]);
                $this->assertResponseOk();
                foreach ($types as $type) {
                    $this->assertStringContainsString('sf-w-' . $type, $preview, "preview {$type}");
                }
                $this->assertStringContainsString('Sample products (preview only)', $preview);
            }
        }
    }

    public function testPageTemplatesVisibilityAndSafeOutput(): void
    {
        $other = $this->createPage(self::A, $this->owner, 'Not live yet')['uuid'];
        $uuid = $this->createPage(self::A, $this->owner, 'Campaign', ['template' => 'landing'])['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, [
            'seo_title' => 'Summer campaign',
            'seo_description' => 'Our summer offers.',
            'content' => self::content([
                ['type' => 'heading', 'settings' => ['text' => '<b>Bold?</b>'], 'hidden_on' => ['phone']],
                ['type' => 'button', 'settings' => ['label' => 'Unpublished', 'link' => ['kind' => 'page', 'page' => $other]]],
                ['type' => 'countdown', 'settings' => ['ends_at' => '2030-01-01T10:00']],
            ], ['settings' => ['background' => 'primary', 'padding' => 'l'], 'hidden_on' => ['desktop']]),
        ]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $html = $this->html(self::A, '/pages/campaign');
        $this->assertResponseOk();
        $this->assertStringContainsString('<title>Summer campaign | ', $html);
        $this->assertStringContainsString('<meta name="description" content="Our summer offers.">', $html);
        $this->assertStringNotContainsString('sf-page-title', $html, 'landing: no page title');
        $this->assertStringNotContainsString('aria-label="Main"', $html, 'landing: no main menu');
        $this->assertStringContainsString('&lt;b&gt;Bold?&lt;/b&gt;', $html, 'text is escaped');
        $this->assertStringContainsString('sf-bg-primary', $html);
        $this->assertMatchesRegularExpression('/<section class="[^"]*d-block d-md-block d-lg-none"/', $html, 'section hidden on desktop');
        $this->assertMatchesRegularExpression('/sf-w-heading d-none d-md-block d-lg-block/', $html, 'widget hidden on phone');
        $this->assertStringContainsString('aria-disabled="true">Unpublished</span>', $html, 'link to an unpublished page is plain text');
        $this->assertMatchesRegularExpression('/data-sf-countdown data-ends="\d{13}"/', $html);
        $csp = $this->_response->getHeaderLine('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
    }

    public function testSectionsWaitingForProductsLeaveNoEmptyBand(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Shop teaser')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => ['schema' => 1, 'sections' => [
            ['id' => 's1', 'columns' => [['id' => 'c1', 'widgets' => [['id' => 'w1', 'type' => 'product_grid']]]]],
            ['id' => 's2', 'columns' => [['id' => 'c2', 'widgets' => [['id' => 'w2', 'type' => 'heading']]]]],
            ['id' => 's3', 'settings' => ['background' => 'accent'], 'columns' => [['id' => 'c3', 'widgets' => []]]],
        ]]]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $html = $this->html(self::A, '/pages/shop-teaser');
        $this->assertStringNotContainsString('id="s1"', $html, 'only product widgets: not shown until Phase 07');
        $this->assertStringContainsString('id="s2"', $html);
        $this->assertStringContainsString('id="s3"', $html, 'a deliberately empty section stays');
        $preview = $this->html(self::A, '/__pages/preview/' . $uuid, ['STAFFSESSID' => $this->owner]);
        $this->assertStringContainsString('id="s1"', $preview, 'previews show the sample products');
    }

    public function testVideosUseThePrivacyEmbedAndOpenTheCsp(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Video')['uuid'];
        $this->savePage(self::A, $this->owner, $uuid, ['content' => self::content([
            ['type' => 'video', 'settings' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => 'How we make it']],
        ])]);
        $this->publishPage(self::A, $this->owner, $uuid);
        $html = $this->html(self::A, '/pages/video');
        $this->assertStringContainsString('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0"', $html);
        $this->assertStringContainsString('title="How we make it"', $html);
        $this->assertStringContainsString('frame-src https://www.youtube-nocookie.com', $this->_response->getHeaderLine('Content-Security-Policy'));
    }

    public function testFullWidthPagesHaveNoTitleAndDefaultPagesDo(): void
    {
        $full = $this->createPage(self::A, $this->owner, 'Lookbook', ['template' => 'full_width'])['uuid'];
        $this->publishPage(self::A, $this->owner, $full);
        $this->assertStringNotContainsString('sf-page-title', $this->html(self::A, '/pages/lookbook'));
        $this->assertStringContainsString('aria-label="Main"', (string)$this->_response->getBody());
        $plain = $this->createPage(self::A, $this->owner, 'Terms')['uuid'];
        $this->publishPage(self::A, $this->owner, $plain);
        $this->assertStringContainsString('<h1 class="sf-page-title">Terms</h1>', $this->html(self::A, '/pages/terms'));
    }

    public function testMaintenanceModeAppliesToPages(): void
    {
        $uuid = $this->createPage(self::A, $this->owner, 'Info')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->call(self::A, 'patch', '/api/v1/admin/settings', ['storefront' => ['status' => 'maintenance']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->html(self::A, '/pages/info');
        $this->assertResponseCode(503);
        $this->html(self::A, '/pages/info', ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
    }
}
