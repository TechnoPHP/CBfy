<?php
declare(strict_types=1);

namespace App\Storefront\Design;

use Cake\Core\Configure;
use JsonException;

/**
 * Layouts and themes shipped as files (Phase 05, decision P5-D2):
 *
 * - storefront/layouts/<code>/layout.json (+ templates/, styles/, optional themes/*.json that
 *   belong only to that layout)
 * - storefront/themes/<code>.json (shared themes, usable with every layout that allows them)
 *
 * Adding a layout or a theme = adding its folder/file; nothing else changes. A broken manifest
 * is skipped (not offered) and reported by problems(); a test checks every shipped file.
 * Extra roots (Configure `Storefront.designPaths`) let tests add test-only layouts/themes.
 */
final class FileDesignCatalog implements DesignCatalog
{
    private const CODE = '/^[a-z][a-z0-9_-]{1,39}$/';

    /**
     * @var array<string, \App\Storefront\Design\LayoutDefinition>|null
     */
    private ?array $layouts = null;

    /**
     * @var array<string, \App\Storefront\Design\ThemeDefinition>
     */
    private array $themes = [];

    /**
     * @var list<string>
     */
    private array $problems = [];

    /**
     * @param list<string>|null $roots Folders containing layouts/ and themes/ (default: ROOT/storefront + Configure).
     */
    public function __construct(private readonly ?array $roots = null)
    {
    }

    /**
     * @inheritDoc
     */
    public function layouts(): array
    {
        $this->load();

        return $this->layouts ?? [];
    }

    /**
     * @inheritDoc
     */
    public function layout(string $code): ?LayoutDefinition
    {
        return $this->layouts()[$code] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function themes(): array
    {
        $this->load();

        return $this->themes;
    }

    /**
     * @inheritDoc
     */
    public function theme(string $code): ?ThemeDefinition
    {
        return $this->themes()[$code] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function themesFor(LayoutDefinition $layout): array
    {
        return array_filter(
            $this->themes(),
            fn(ThemeDefinition $theme): bool => $this->layoutAccepts($layout, $theme->code),
        );
    }

    /**
     * @inheritDoc
     */
    public function layoutAccepts(LayoutDefinition $layout, string $themeCode): bool
    {
        $theme = $this->theme($themeCode);
        if ($theme === null) {
            return false;
        }
        if ($theme->layoutCode !== null) {
            return $theme->layoutCode === $layout->code;
        }

        return $layout->allowsTheme($themeCode);
    }

    /**
     * @inheritDoc
     */
    public function problems(): array
    {
        $this->load();

        return $this->problems;
    }

    /**
     * @return void
     */
    private function load(): void
    {
        if ($this->layouts !== null) {
            return;
        }
        $layouts = [];
        $roots = $this->roots ?? array_merge(
            [ROOT . DS . 'storefront'],
            array_values(array_filter((array)Configure::read('Storefront.designPaths', []), 'is_string')),
        );
        foreach ($roots as $root) {
            foreach (glob($root . DS . 'themes' . DS . '*.json') ?: [] as $file) {
                $this->loadTheme($file, null);
            }
        }
        foreach ($roots as $root) {
            foreach (glob($root . DS . 'layouts' . DS . '*' . DS . 'layout.json') ?: [] as $file) {
                $layout = $this->loadLayout($file);
                if ($layout === null) {
                    continue;
                }
                $layouts[$layout->code] = $layout;
                foreach (glob($layout->directory . 'themes' . DS . '*.json') ?: [] as $themeFile) {
                    $this->loadTheme($themeFile, $layout->code);
                }
            }
        }
        uasort($layouts, fn(LayoutDefinition $a, LayoutDefinition $b): int => strcmp($a->name, $b->name));
        $this->layouts = $layouts;
        uasort($this->themes, fn(ThemeDefinition $a, ThemeDefinition $b): int => strcmp($a->name, $b->name));
    }

    /**
     * @param string $file layout.json
     * @return \App\Storefront\Design\LayoutDefinition|null
     */
    private function loadLayout(string $file): ?LayoutDefinition
    {
        $data = $this->read($file);
        $folder = basename(dirname($file));
        if ($data === null) {
            return null;
        }
        $code = $data['code'] ?? null;
        $problems = [];
        if (!is_string($code) || !preg_match(self::CODE, $code) || $code !== $folder) {
            $problems[] = 'code must match the folder name';
        }
        foreach (['name', 'version', 'description'] as $key) {
            if (!is_string($data[$key] ?? null) || $data[$key] === '') {
                $problems[] = "{$key} is required";
            }
        }
        $features = $data['features'] ?? [];
        if (!is_array($features) || !array_is_list($features) || array_filter($features, fn($f) => !is_string($f))) {
            $problems[] = 'features must be a list of text';
        }
        $allow = $data['themes']['allow'] ?? 'all';
        if ($allow !== 'all' && (!is_array($allow) || !array_is_list($allow))) {
            $problems[] = 'themes.allow must be "all" or a list of theme codes';
        }
        $problems = array_merge($problems, LayoutSettingsValidator::schemaProblems($data['settings'] ?? null));
        $required = [
            'layout/default.php',
            'Storefront/home.php',
            'Storefront/not_found.php',
            'Storefront/maintenance.php',
        ];
        foreach ($required as $template) {
            if (!is_file(dirname($file) . DS . 'templates' . DS . str_replace('/', DS, $template))) {
                $problems[] = "missing templates/{$template}";
            }
        }
        if ($problems !== []) {
            $this->problems[] = "Layout {$folder}: " . implode('; ', $problems);

            return null;
        }

        /** @var array<string, array{label: string, fields: array<string, array<string, mixed>>}> $settings */
        $settings = $data['settings'];

        return new LayoutDefinition(
            (string)$code,
            (string)$data['name'],
            (string)$data['version'],
            (string)$data['description'],
            array_values(array_map('strval', (array)$features)),
            $allow === 'all' ? null : array_values(array_map('strval', (array)$allow)),
            $settings,
            dirname($file) . DS,
        );
    }

    /**
     * @param string $file Theme JSON.
     * @param string|null $layoutCode Owning layout, or null for a shared theme.
     * @return void
     */
    private function loadTheme(string $file, ?string $layoutCode): void
    {
        $data = $this->read($file);
        if ($data === null) {
            return;
        }
        $name = basename($file, '.json');
        $code = $data['code'] ?? null;
        $problems = [];
        if (!is_string($code) || !preg_match(self::CODE, $code) || $code !== $name) {
            $problems[] = 'code must match the file name';
        } elseif (isset($this->themes[$code])) {
            $problems[] = 'a theme with this code already exists';
        }
        if (!is_string($data['name'] ?? null) || $data['name'] === '') {
            $problems[] = 'name is required';
        }
        foreach (ThemeTokens::validate($data['tokens'] ?? null, true) as $token => $errors) {
            $problems[] = "{$token}: " . implode(' ', $errors);
        }
        if ($problems !== []) {
            $this->problems[] = "Theme {$name}: " . implode('; ', $problems);

            return;
        }
        /** @var array<string, mixed> $tokens */
        $tokens = $data['tokens'];
        $this->themes[(string)$code] = new ThemeDefinition(
            (string)$code,
            (string)$data['name'],
            is_string($data['description'] ?? null) ? $data['description'] : '',
            ThemeTokens::resolve($tokens),
            $layoutCode,
        );
    }

    /**
     * @param string $file File.
     * @return array<string, mixed>|null
     */
    private function read(string $file): ?array
    {
        try {
            $data = json_decode((string)file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->problems[] = 'Invalid JSON: ' . basename(dirname($file)) . '/' . basename($file);

            return null;
        }

        return is_array($data) ? $data : null;
    }
}
