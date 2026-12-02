<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\Helper\ViteHelper;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use RuntimeException;

class ViteHelperTest extends TestCase
{
    private string $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manifest = TMP . 'vite-manifest-test.json';
        file_put_contents($this->manifest, json_encode([
            'src/main.tsx' => ['file' => 'assets/admin-abc.js', 'css' => ['assets/admin-abc.css'], 'isEntry' => true],
        ], JSON_THROW_ON_ERROR));
        Configure::write('Vite.devServerUrl', null);
    }

    protected function tearDown(): void
    {
        if (is_file($this->manifest)) {
            unlink($this->manifest);
        }
        parent::tearDown();
    }

    private function helper(?string $manifest = null): ViteHelper
    {
        return new ViteHelper(new View(), ['manifestPath' => $manifest ?? $this->manifest]);
    }

    public function testEmitsTagsFromManifest(): void
    {
        $html = $this->helper()->entry('src/main.tsx');

        $this->assertStringContainsString('<link rel="stylesheet" href="/build/assets/admin-abc.css">', $html);
        $this->assertStringContainsString('<script type="module" src="/build/assets/admin-abc.js"></script>', $html);
    }

    public function testUnknownEntryFailsLoudly(): void
    {
        $this->expectException(RuntimeException::class);
        $this->helper()->entry('src/missing.tsx');
    }

    public function testMissingManifestFailsLoudly(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('npm run build');
        $this->helper(TMP . 'does-not-exist.json')->entry('src/main.tsx');
    }

    public function testDevServerUsedOnlyInDebug(): void
    {
        Configure::write('Vite.devServerUrl', 'http://localhost:5173/');

        Configure::write('debug', true);
        $dev = $this->helper()->entry('src/main.tsx');
        $this->assertStringContainsString('http://localhost:5173/@vite/client', $dev);
        $this->assertStringContainsString('http://localhost:5173/src/main.tsx', $dev);

        Configure::write('debug', false);
        $prod = $this->helper()->entry('src/main.tsx');
        $this->assertStringNotContainsString('5173', $prod);
    }
}
