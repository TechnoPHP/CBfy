<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Tenancy\TenancyFactory;
use App\Test\TestCase\Tenancy\TenantRegistryWriterTest;
use Cake\Cache\Cache;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * The admin SPA shell. Requires the frontend build (webroot/build/manifest.json);
 * CI runs `npm run build` before PHPUnit. Since Phase 02 it exists only on a store host.
 */
class SpaControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('tenant_registry');
        // Registry row only: rendering the shell never opens the tenant database.
        TenancyFactory::writer()->apply('spa-tenant', TenantRegistryWriterTest::payload(
            ['display_name' => 'Shop <b>One</b>'],
            'tnt_spa',
            'shop.test.local',
        ));
    }

    public function testAdminShellRendersMountPointAndBuiltAssets(): void
    {
        $this->get('http://shop.test.local/admin');

        $this->assertResponseOk();
        $this->assertResponseContains('<div id="admin-root">');
        $this->assertResponseRegExp('#<script type="module" src="/build/assets/admin-[A-Za-z0-9_-]+\.js"></script>#');
        $this->assertResponseRegExp('#<link rel="stylesheet" href="/build/assets/admin-[A-Za-z0-9_-]+\.css">#');
        $this->assertResponseContains('noindex');
        $this->assertResponseContains('<title>Shop &lt;b&gt;One&lt;/b&gt; admin</title>');
        $this->assertHeader('X-Frame-Options', 'DENY');
    }

    public function testDeepLinksServeTheSameShell(): void
    {
        $this->get('http://shop.test.local/admin/system');
        $this->assertResponseOk();
        $this->assertResponseContains('<div id="admin-root">');
    }

    public function testAdminDoesNotExistOnThePlatformHost(): void
    {
        $this->get('/admin');
        $this->assertResponseCode(404);
        $this->assertResponseContains('Store not found');
    }

    public function testRemovedFallbackRoutesAreNotReachable(): void
    {
        // Skeleton fallbacks() would have exposed /spa/admin and /pages-style URLs.
        $this->get('/spa/admin');
        $this->assertResponseCode(404);
    }
}
