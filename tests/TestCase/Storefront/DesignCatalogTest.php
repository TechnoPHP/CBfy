<?php
declare(strict_types=1);

namespace App\Test\TestCase\Storefront;

use App\Storefront\Design\FileDesignCatalog;
use App\Storefront\Design\LayoutSettingsValidator;
use App\Storefront\Design\ThemeTokens;
use Cake\TestSuite\TestCase;

/**
 * Layouts and themes (Phase 05): the shipped catalog is valid, themes and layouts combine through
 * the shared token contract, invalid settings are refused, and new layouts/themes are picked up
 * from files alone.
 */
class DesignCatalogTest extends TestCase
{
    private string $tmp = '';

    protected function tearDown(): void
    {
        if ($this->tmp !== '' && is_dir($this->tmp)) {
            self::removeDir($this->tmp);
        }
        parent::tearDown();
    }

    public function testShippedLayoutsAndThemesAreValid(): void
    {
        $catalog = new FileDesignCatalog();
        $this->assertSame([], $catalog->problems());
        $this->assertSame(['classic', 'minimal'], array_keys($catalog->layouts()));
        $this->assertEqualsCanonicalizing(['daylight', 'midnight', 'terracotta', 'meadow'], array_keys($catalog->themes()));
        foreach ($catalog->layouts() as $layout) {
            // Every layout accepts every shared theme (P5-D5: shared themes; layouts may limit).
            $this->assertCount(4, $catalog->themesFor($layout), $layout->code);
            // Defaults validate against the layout's own schema.
            [$errors] = LayoutSettingsValidator::validate(
                $layout->settings,
                LayoutSettingsValidator::resolve($layout->settings, []),
                fn(int $id): ?string => null,
            );
            $this->assertSame([], $errors, $layout->code);
        }
    }

    public function testPlatformThemesPassWcagAaContrast(): void
    {
        foreach ((new FileDesignCatalog())->themes() as $theme) {
            $this->assertSame([], ThemeTokens::contrastWarnings($theme->tokens), $theme->code);
        }
    }

    public function testTokenValidationRefusesAnythingButSafeValues(): void
    {
        $bad = [
            'primary' => 'red;background:url(https://evil.test/x)',
            'text' => '#12345',
            'background' => '#zzzzzz',
            'heading_font' => 'Comic Sans", evil',
            'base_size' => 40,
            'heading_weight' => '950',
            'not_a_token' => '#ffffff',
        ];
        $errors = ThemeTokens::validate($bad, false);
        $this->assertEqualsCanonicalizing(array_keys($bad), array_keys($errors));
        $this->assertArrayHasKey('tokens', ThemeTokens::validate('nope', false));
        $this->assertArrayHasKey('tokens', ThemeTokens::validate(['#fff'], false));

        // A complete theme must define every color that has no fallback.
        $this->assertArrayHasKey('primary', ThemeTokens::validate(['text' => '#000000'], true));
    }

    public function testCssContainsOnlyValidatedValuesAndFallbacksAreFilled(): void
    {
        $theme = (new FileDesignCatalog())->theme('daylight');
        $this->assertNotNull($theme);
        $tokens = $theme->tokens;
        $tokens['primary'] = '#abcdef;}body{display:none';
        $css = ThemeTokens::css($tokens);
        $this->assertStringNotContainsString('display:none', $css);
        $this->assertStringNotContainsString('--sf-primary:', $css);
        $this->assertStringContainsString('--sf-text:#0f172a;--sf-text-rgb:15,23,42;', $css);

        // Missing optional tokens take their fallback (e.g. link = primary).
        $partial = ThemeTokens::resolve(['primary' => '#112233', 'on_primary' => '#ffffff'] + array_diff_key($theme->tokens, ['link' => 1, 'primary' => 1]));
        $this->assertSame('#112233', $partial['link']);
    }

    public function testContrastWarningsFindUnreadablePairs(): void
    {
        $tokens = (new FileDesignCatalog())->theme('daylight')?->tokens ?? [];
        $tokens['text'] = '#f0f0f0';
        $labels = array_column(ThemeTokens::contrastWarnings($tokens), 'text');
        $this->assertContains('text', $labels);
        $this->assertEqualsWithDelta(21.0, ThemeTokens::contrast('#000000', '#ffffff'), 0.01);
    }

    public function testLayoutSettingsValidation(): void
    {
        $layout = (new FileDesignCatalog())->layout('classic');
        $this->assertNotNull($layout);
        $assets = fn(int $id): ?string => [1 => 'logo', 2 => 'favicon'][$id] ?? null;
        [$errors, $clean] = LayoutSettingsValidator::validate($layout->settings, [
            'hero' => ['heading' => '<script>alert(1)</script>', 'button_link' => 'javascript:alert(1)'],
            'header' => ['announcement_link' => '//evil.test/x', 'sticky' => 'yes'],
            'navigation' => ['style' => 'marquee'],
            'responsive' => ['products_desktop' => 9],
            'brand' => ['logo' => 2, 'favicon' => 99],
            'footer' => ['social_links' => ['facebook' => 'http://facebook.com/x', 'myspace' => 'https://x.test']],
            'unknown' => ['x' => 1],
            'layout' => ['nope' => 'x'],
        ], $assets);
        $this->assertEqualsCanonicalizing([
            'hero.button_link',
            'header.announcement_link',
            'header.sticky',
            'navigation.style',
            'responsive.products_desktop',
            'brand.logo',
            'brand.favicon',
            'footer.social_links',
            'unknown',
            'layout.nope',
        ], array_keys($errors));
        // Text is data: kept as typed and escaped by the templates on output.
        $this->assertSame('<script>alert(1)</script>', $clean['hero']['heading']);

        [$errors, $clean] = LayoutSettingsValidator::validate($layout->settings, [
            'hero' => ['button_link' => '/pages/sale?x=1', 'text' => "Line one\nLine two"],
            'brand' => ['logo' => 1, 'favicon' => null],
            'footer' => ['social_links' => ['instagram' => 'https://instagram.com/store', 'x' => '']],
        ], $assets);
        $this->assertSame([], $errors);
        $this->assertSame(['instagram' => 'https://instagram.com/store'], $clean['footer']['social_links']);
    }

    public function testStoredSettingsAreReValidatedWhenAManifestChanges(): void
    {
        $layout = (new FileDesignCatalog())->layout('minimal');
        $this->assertNotNull($layout);
        $resolved = LayoutSettingsValidator::resolve($layout->settings, [
            'navigation' => ['style' => 'bar', 'removed_field' => 1],
            'hero' => ['heading' => 'Kept'],
            'removed_group' => ['x' => 1],
        ]);
        $this->assertSame('uppercase', $resolved['navigation']['style'], 'an option the layout no longer has falls back to the default');
        $this->assertArrayNotHasKey('removed_field', $resolved['navigation']);
        $this->assertArrayNotHasKey('removed_group', $resolved);
        $this->assertSame('Kept', $resolved['hero']['heading']);
    }

    public function testNewLayoutsAndThemesArePickedUpFromFilesAlone(): void
    {
        $root = $this->fixtureRoot();
        // A shared theme file and a layout folder (with its own theme), nothing else.
        file_put_contents($root . '/themes/test_ocean.json', (string)json_encode([
            'code' => 'test_ocean',
            'name' => 'Test Ocean',
            'tokens' => (new FileDesignCatalog())->theme('meadow')?->tokens,
        ]));
        $this->copyLayout('minimal', $root . '/layouts/test_strict', [
            'code' => 'test_strict',
            'name' => 'Test Strict',
            'themes' => ['allow' => ['daylight']],
        ]);
        mkdir($root . '/layouts/test_strict/themes');
        file_put_contents($root . '/layouts/test_strict/themes/test_own.json', (string)json_encode([
            'code' => 'test_own',
            'name' => 'Test Own',
            'tokens' => (new FileDesignCatalog())->theme('midnight')?->tokens,
        ]));

        $catalog = new FileDesignCatalog([ROOT . DS . 'storefront', $root]);
        $this->assertSame([], $catalog->problems());
        $this->assertArrayHasKey('test_strict', $catalog->layouts());
        $this->assertArrayHasKey('test_ocean', $catalog->themes());
        $strict = $catalog->layout('test_strict');
        $this->assertNotNull($strict);
        $this->assertEqualsCanonicalizing(['daylight', 'test_own'], array_keys($catalog->themesFor($strict)));
        $classic = $catalog->layout('classic');
        $this->assertNotNull($classic);
        $this->assertTrue($catalog->layoutAccepts($classic, 'test_ocean'));
        $this->assertFalse($catalog->layoutAccepts($classic, 'test_own'), 'a layout-bundled theme belongs to that layout only');
    }

    public function testBrokenManifestsAreSkippedAndReported(): void
    {
        $root = $this->fixtureRoot();
        file_put_contents($root . '/themes/broken.json', '{"code": "broken", "name": "Broken", "tokens": {"primary": "red"}}');
        file_put_contents($root . '/themes/notjson.json', '{nope');
        $this->copyLayout('classic', $root . '/layouts/bad_layout', [
            'code' => 'bad_layout',
            'settings' => ['hero' => ['label' => 'Hero', 'fields' => ['x' => ['type' => 'php', 'label' => 'X', 'default' => '']]]],
        ]);
        $catalog = new FileDesignCatalog([ROOT . DS . 'storefront', $root]);
        $this->assertArrayNotHasKey('broken', $catalog->themes());
        $this->assertArrayNotHasKey('bad_layout', $catalog->layouts());
        $problems = implode("\n", $catalog->problems());
        $this->assertStringContainsString('Theme broken', $problems);
        $this->assertStringContainsString('Invalid JSON', $problems);
        $this->assertStringContainsString('Layout bad_layout', $problems);
        $this->assertCount(2, $catalog->layouts());
    }

    /**
     * @return string
     */
    private function fixtureRoot(): string
    {
        $this->tmp = TMP . 'design-catalog-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . '/themes', 0777, true);
        mkdir($this->tmp . '/layouts', 0777, true);

        return $this->tmp;
    }

    /**
     * @param string $from Shipped layout code.
     * @param string $to Target folder.
     * @param array<string, mixed> $overrides Manifest overrides.
     * @return void
     */
    private function copyLayout(string $from, string $to, array $overrides): void
    {
        $source = ROOT . DS . 'storefront' . DS . 'layouts' . DS . $from;
        self::copyDir($source, $to);
        $manifest = json_decode((string)file_get_contents($source . '/layout.json'), true);
        file_put_contents($to . '/layout.json', (string)json_encode(array_replace($manifest, $overrides)));
    }

    private static function copyDir(string $from, string $to): void
    {
        mkdir($to, 0777, true);
        foreach (scandir($from) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("{$from}/{$item}") ? self::copyDir("{$from}/{$item}", "{$to}/{$item}") : copy("{$from}/{$item}", "{$to}/{$item}");
        }
    }

    private static function removeDir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("{$dir}/{$item}") ? self::removeDir("{$dir}/{$item}") : unlink("{$dir}/{$item}");
        }
        rmdir($dir);
    }
}
