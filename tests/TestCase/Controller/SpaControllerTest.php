<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * The admin SPA shell. Requires the frontend build (webroot/build/manifest.json);
 * CI runs `npm run build` before PHPUnit.
 */
class SpaControllerTest extends TestCase
{
    use IntegrationTestTrait;

    public function testAdminShellRendersMountPointAndBuiltAssets(): void
    {
        $this->get('/admin');

        $this->assertResponseOk();
        $this->assertResponseContains('<div id="admin-root">');
        $this->assertResponseRegExp('#<script type="module" src="/build/assets/admin-[A-Za-z0-9_-]+\.js"></script>#');
        $this->assertResponseRegExp('#<link rel="stylesheet" href="/build/assets/admin-[A-Za-z0-9_-]+\.css">#');
        $this->assertResponseContains('noindex');
        $this->assertHeader('X-Frame-Options', 'DENY');
    }

    public function testDeepLinksServeTheSameShell(): void
    {
        $this->get('/admin/system');
        $this->assertResponseOk();
        $this->assertResponseContains('<div id="admin-root">');
    }

    public function testRemovedFallbackRoutesAreNotReachable(): void
    {
        // Skeleton fallbacks() would have exposed /spa/admin and /pages-style URLs.
        $this->get('/spa/admin');
        $this->assertResponseCode(404);
    }
}
