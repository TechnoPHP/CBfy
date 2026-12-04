<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Storefront;

use App\Storefront\Design\FileDesignCatalog;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Public storefront (Phase 05): live design only, drafts invisible until published, previews
 * only for admins with design.view, responsive markup for every layout × theme, maintenance and
 * 404 pages, security headers, and store isolation.
 */
class StorefrontTest extends AuthTestCase
{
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
     * GET an HTML page on a store host.
     *
     * @param string $store Store.
     * @param string $path Path.
     * @param array<string, string> $cookies Cookies.
     * @return string Body.
     */
    private function page(string $store, string $path, array $cookies = []): string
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

    /**
     * @param array<string, mixed> $data Draft changes.
     * @return void
     */
    private function saveDraft(array $data): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $revision = $this->json()['data']['revision'];
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', $data + ['revision' => $revision], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
    }

    /**
     * @return void
     */
    private function publish(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => $this->json()['data']['revision']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
    }

    public function testANewStoreShowsTheDefaultDesign(): void
    {
        $html = $this->page(self::A, '/');
        $this->assertResponseOk();
        $this->assertStringContainsString('class="sf-classic', $html);
        $this->assertStringContainsString('--sf-primary:#1d4ed8;', $html, 'Daylight');
        $this->assertStringContainsString('<meta name="viewport" content="width=device-width, initial-scale=1">', $html);
        $this->assertStringContainsString('<html lang="en-IN">', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringNotContainsString('Sample content', $html, 'sample products appear only in previews');
        $this->assertStringNotContainsString('sf-admin-bar', $html);
        $this->assertResponseNotContains('CakePHP');
    }

    public function testDraftsDoNotAffectTheStorefrontUntilPublished(): void
    {
        $this->saveDraft([
            'layout_code' => 'minimal',
            'theme' => ['source' => 'platform', 'ref' => 'terracotta'],
            'layout_settings' => ['hero' => ['heading' => 'Draft heading']],
        ]);
        $html = $this->page(self::A, '/');
        $this->assertStringContainsString('sf-classic', $html);
        $this->assertStringNotContainsString('Draft heading', $html);
        $this->assertStringNotContainsString('#a8461f', $html);

        $this->publish();
        $html = $this->page(self::A, '/');
        $this->assertStringContainsString('sf-minimal', $html);
        $this->assertStringContainsString('Draft heading', $html);
        $this->assertStringContainsString('--sf-primary:#a8461f;', $html);

        // Another store is not affected.
        $html = $this->page(self::B, '/');
        $this->assertStringContainsString('sf-classic', $html);
        $this->assertStringNotContainsString('Draft heading', $html);
    }

    public function testPreviewsOnlyForAdminsWhoMayViewTheDesign(): void
    {
        $this->saveDraft(['layout_settings' => ['hero' => ['heading' => 'Secret draft']]]);

        // Anonymous visitor and customer: the parameter is ignored.
        $html = $this->page(self::A, '/?preview=draft');
        $this->assertStringNotContainsString('Secret draft', $html);
        $this->ensureRole(self::A, 'no_design', ['account.self']);
        $this->createStaff(self::A, 'clerk@alpha.test', 'no_design');
        $clerk = $this->loginStaff(self::A, 'clerk@alpha.test');
        $html = $this->page(self::A, '/?preview=draft', ['STAFFSESSID' => $clerk]);
        $this->assertStringNotContainsString('Secret draft', $html);

        // Admin with design.view: the draft, marked, not indexable, not cached, framable by the admin only.
        $html = $this->page(self::A, '/?preview=draft', ['STAFFSESSID' => $this->owner]);
        $this->assertStringContainsString('Secret draft', $html);
        $this->assertStringContainsString('Preview of your draft design', $html);
        $this->assertStringContainsString('Sample content, preview only', $html);
        $this->assertStringContainsString('noindex', $html);
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertHeaderContains('Content-Security-Policy', "frame-ancestors 'self'");

        // Old versions.
        $this->publish();
        $this->saveDraft(['layout_settings' => ['hero' => ['heading' => 'Second']]]);
        $this->publish();
        $html = $this->page(self::A, '/?preview_version=1', ['STAFFSESSID' => $this->owner]);
        $this->assertStringContainsString('Secret draft', $html);
        $this->assertStringContainsString('Preview of published version 1', $html);
        $html = $this->page(self::A, '/');
        $this->assertStringContainsString('Second', $html);
    }

    public function testTryOnPreviewForChoosingALayoutAndTheme(): void
    {
        $url = '/__design/preview?layout=minimal&theme=platform:midnight';
        $this->page(self::A, $url);
        $this->assertResponseCode(401);
        $this->ensureRole(self::A, 'no_design', ['account.self']);
        $this->createStaff(self::A, 'clerk@alpha.test', 'no_design');
        $this->page(self::A, $url, ['STAFFSESSID' => $this->loginStaff(self::A, 'clerk@alpha.test')]);
        $this->assertResponseCode(403);

        $html = $this->page(self::A, $url, ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertStringContainsString('sf-minimal', $html);
        $this->assertStringContainsString('--sf-background:#0b1120;', $html);
        $this->assertStringContainsString('Sample content, preview only', $html);
        $this->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertHeader('Cache-Control', 'no-store');

        foreach (['layout=nope&theme=platform:midnight', 'layout=minimal&theme=platform:nope', 'layout=minimal&theme=store:x', 'layout=../x&theme=draft'] as $query) {
            $this->page(self::A, '/__design/preview?' . $query, ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(404, $query);
        }

        // Unsaved colors from the theme editor are validated like any save.
        $tokens = rawurlencode((string)json_encode(['primary' => '#ff6600']));
        $html = $this->page(self::A, "/__design/preview?layout=classic&theme=platform:daylight&tokens={$tokens}", ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertStringContainsString('--sf-primary:#ff6600;', $html);
        $bad = rawurlencode((string)json_encode(['primary' => 'red;}body{display:none']));
        $this->page(self::A, "/__design/preview?layout=classic&theme=platform:daylight&tokens={$bad}", ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);

        // Previews never write.
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM design_drafts'));
        $this->page(self::A, '/__design/preview?layout=classic&theme=draft&page=not_found', ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertResponseContains("couldn't find that page");
    }

    public function testEveryLayoutRendersResponsivelyWithEveryTheme(): void
    {
        $catalog = new FileDesignCatalog();
        foreach ($catalog->layouts() as $layout) {
            foreach ($catalog->themesFor($layout) as $theme) {
                $html = $this->page(self::A, "/__design/preview?layout={$layout->code}&theme=platform:{$theme->code}", ['STAFFSESSID' => $this->owner]);
                $label = "{$layout->code} × {$theme->code}";
                $this->assertResponseOk($label);
                $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $html, $label);
                $this->assertStringContainsString("sf-{$layout->code}", $html, $label);
                $this->assertStringContainsString('--sf-background:' . $theme->tokens['background'] . ';', $html, $label);
                // Mobile menu toggle hidden on large screens, desktop nav hidden on small ones.
                $this->assertStringContainsString('sf-menu-toggle d-lg-none', $html, $label);
                $this->assertStringContainsString('d-none d-lg-block', $html, $label);
                $this->assertStringContainsString('id="sf-mobile-menu"', $html, $label);
                // Responsive product grid from the layout settings.
                $this->assertMatchesRegularExpression('/row-cols-\d row-cols-md-\d row-cols-lg-\d/', $html, $label);
                $this->assertStringContainsString('/build/assets/layout-' . $layout->code, $html, $label);
            }
        }
    }

    public function testTextSettingsAreEscaped(): void
    {
        $this->saveDraft(['layout_settings' => [
            'hero' => ['heading' => '<script>alert("x")</script>', 'text' => '<img src=x onerror=alert(1)>'],
            'header' => ['announcement_enabled' => true, 'announcement_text' => '"><b>bold</b>'],
        ]]);
        $this->publish();
        $html = $this->page(self::A, '/');
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', $html);
    }

    public function testSecurityHeaders(): void
    {
        $this->page(self::A, '/');
        $this->assertHeader('X-Frame-Options', 'DENY');
        $this->assertHeader('X-Content-Type-Options', 'nosniff');
        $csp = $this->_response->getHeaderLine('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertMatchesRegularExpression("/style-src 'self' 'nonce-([A-Za-z0-9_-]+)'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9_-]+)'/", $csp, $m);
        $this->assertStringContainsString('<style nonce="' . $m[1] . '">', (string)$this->_response->getBody());
    }

    public function testMaintenanceMode(): void
    {
        $this->call(self::A, 'patch', '/api/v1/admin/settings', ['storefront' => ['status' => 'maintenance', 'maintenance_message' => 'Back at <b>noon</b>']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();

        $html = $this->page(self::A, '/');
        $this->assertResponseCode(503);
        $this->assertHeader('Retry-After', '3600');
        $this->assertStringContainsString('Back at &lt;b&gt;noon&lt;/b&gt;', $html);
        $this->assertStringContainsString('noindex', $html);
        $this->assertStringNotContainsString('Welcome to our store', $html);

        // Signed-in admins see the store with a notice.
        $html = $this->page(self::A, '/', ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertStringContainsString('Maintenance mode', $html);
        $this->assertStringContainsString('Welcome to our store', $html);

        // A customer session is not a staff session.
        $this->createCustomer(self::A, 'cara@alpha.test');
        $this->page(self::A, '/', ['STAFFSESSID' => $this->loginCustomer(self::A, 'cara@alpha.test')]);
        $this->assertResponseCode(503);
    }

    public function testUnknownPagesUseTheLayouts404(): void
    {
        $html = $this->page(self::A, '/no/such/page');
        $this->assertResponseCode(404);
        $this->assertStringContainsString("couldn't find that page", $html);
        $this->assertStringContainsString('sf-classic', $html);
        $this->assertStringContainsString('noindex', $html);

        // Unknown API paths still answer JSON.
        $this->call(self::A, 'get', '/api/v1/no-such-endpoint');
        $this->assertResponseCode(404);
        $this->assertSame('NOT_FOUND', $this->errorCode());

        // The removed CakePHP pages are gone.
        $this->page(self::A, '/pages/home');
        $this->assertResponseCode(404);
        $this->assertResponseNotContains('CakePHP');
    }

    public function testThePlatformHostHasNoStorefront(): void
    {
        $this->_request = [];
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('http://shopify.local/');
        $this->assertResponseCode(404);
    }
}
