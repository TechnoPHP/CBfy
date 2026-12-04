<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Core\Configure;
use Cake\View\Helper;
use RuntimeException;

/**
 * Emits <script>/<link> tags for a Vite entry point.
 *
 * - Production/default: reads webroot/build/manifest.json (written by `npm run build`).
 * - Development with HMR: when debug is on AND Vite.devServerUrl is configured
 *   (env VITE_DEV_SERVER_URL), assets are loaded from the Vite dev server.
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class ViteHelper extends Helper
{
    /**
     * @var array<string, mixed>
     */
    protected array $_defaultConfig = [
        'manifestPath' => WWW_ROOT . 'build' . DS . 'manifest.json',
        'baseUrl' => '/build/',
    ];

    /**
     * @var array<string, array<string, mixed>>|null
     */
    private ?array $manifest = null;

    /**
     * Render tags for an entry, e.g. 'src/main.tsx'.
     *
     * @param string $entry Entry key as it appears in the Vite manifest.
     * @return string HTML.
     */
    public function entry(string $entry): string
    {
        $devServer = $this->devServerUrl();
        if ($devServer !== null) {
            return $this->devTags($devServer, $entry);
        }

        $chunk = $this->manifest()[$entry] ?? null;
        if (!is_array($chunk) || !isset($chunk['file']) || !is_string($chunk['file'])) {
            throw new RuntimeException(sprintf('Vite entry "%s" not found in manifest. Run `npm run build`.', $entry));
        }

        $base = (string)$this->getConfig('baseUrl');
        $html = '';
        foreach ((array)($chunk['css'] ?? []) as $css) {
            $html .= sprintf('<link rel="stylesheet" href="%s">', h($base . $css)) . "\n";
        }
        $html .= sprintf('<script type="module" src="%s"></script>', h($base . $chunk['file'])) . "\n";

        return $html;
    }

    /**
     * Stylesheet tags for a CSS-only entry (Phase 05 storefront layouts), e.g.
     * '../storefront/layouts/classic/styles/layout.scss'.
     *
     * @param string $entry Entry key as it appears in the Vite manifest.
     * @return string HTML.
     */
    public function styles(string $entry): string
    {
        $devServer = $this->devServerUrl();
        if ($devServer !== null) {
            $absolute = str_replace(DS, '/', (string)realpath(ROOT . DS . 'frontend' . DS . $entry));

            return sprintf(
                '<script type="module" src="%s/@fs/%s"></script>',
                h($devServer),
                h(ltrim($absolute, '/')),
            ) . "\n";
        }
        $chunk = $this->manifest()[$entry] ?? null;
        if (!is_array($chunk) || !isset($chunk['file']) || !is_string($chunk['file'])) {
            throw new RuntimeException(sprintf('Vite entry "%s" not found in manifest. Run `npm run build`.', $entry));
        }
        $base = (string)$this->getConfig('baseUrl');
        $files = array_merge(
            str_ends_with($chunk['file'], '.css') ? [$chunk['file']] : [],
            array_map('strval', (array)($chunk['css'] ?? [])),
        );
        $html = '';
        foreach ($files as $css) {
            $html .= sprintf('<link rel="stylesheet" href="%s">', h($base . $css)) . "\n";
        }

        return $html;
    }

    /**
     * Whether the Vite dev server is in use (its origin must then be allowed by the CSP).
     *
     * @return string|null
     */
    public function devServer(): ?string
    {
        return $this->devServerUrl();
    }

    /**
     * Dev server URL, only honoured in debug mode.
     *
     * @return string|null
     */
    private function devServerUrl(): ?string
    {
        $url = Configure::read('Vite.devServerUrl');
        if (!Configure::read('debug') || !is_string($url) || $url === '') {
            return null;
        }

        return rtrim($url, '/');
    }

    /**
     * Tags for the Vite dev server, including the React Fast Refresh preamble.
     *
     * @param string $server Dev server base URL.
     * @param string $entry Entry path.
     * @return string
     */
    private function devTags(string $server, string $entry): string
    {
        $s = h($server);

        return <<<HTML
<script type="module">
import RefreshRuntime from '{$s}/@react-refresh'
RefreshRuntime.injectIntoGlobalHook(window)
window.\$RefreshReg\$ = () => {}
window.\$RefreshSig\$ = () => (type) => type
window.__vite_plugin_react_preamble_installed__ = true
</script>
<script type="module" src="{$s}/@vite/client"></script>
<script type="module" src="{$s}/{$this->escapePath($entry)}"></script>

HTML;
    }

    /**
     * @param string $path Relative path.
     * @return string
     */
    private function escapePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }
        $path = (string)$this->getConfig('manifestPath');
        if (!is_file($path)) {
            throw new RuntimeException(
                'Frontend build missing (webroot/build/manifest.json). Run `npm run build` in frontend/.',
            );
        }
        $decoded = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        $this->manifest = is_array($decoded) ? $decoded : [];

        return $this->manifest;
    }
}
