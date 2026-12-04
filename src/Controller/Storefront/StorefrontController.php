<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Storefront\StorefrontPage;
use App\Tenancy\TenantContextHolder;
use App\View\StorefrontView;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * Base for public storefront pages (Phase 05, decision P5-D1: server-rendered PHP pages).
 *
 * - Store host only (the platform host gets the "no store here" page).
 * - Renders the LIVE design unless a signed-in admin whose role has design.view asks for a
 *   preview; preview parameters from anyone else are ignored.
 * - Security headers: CSP with a nonce for the one inline <style> (theme tokens), no inline
 *   scripts; frames: none for public pages, same origin for previews (the admin embeds them).
 */
abstract class StorefrontController extends Controller
{
    /**
     * Render a storefront page.
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param array<string, mixed> $design Design (live, version, draft or combination).
     * @param string $template home|not_found|maintenance
     * @param array<string, mixed> $options status, title, noindex, sample, adminBar, frame ('none'|'self'), cache
     * @return \Cake\Http\Response
     */
    protected function renderPage(StorefrontPage $page, array $design, string $template, array $options = []): Response
    {
        TenantContextHolder::require();
        $layout = $page->renderer->layoutFor($design);
        $vars = $page->renderer->viewVars($design);
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $settings = $vars['settings'];
        $layoutSettings = $settings['layout'] ?? [];
        $bodyClass = implode(' ', [
            'sf-width-' . ($layoutSettings['page_width'] ?? 'standard'),
            'sf-spacing-' . ($layoutSettings['spacing'] ?? 'comfortable'),
            'sf-corners-' . ($layoutSettings['corners'] ?? 'soft'),
        ]);
        $logoWidth = (int)($settings['brand']['logo_width'] ?? 150);
        $noindex = (bool)($options['noindex'] ?? false);
        $title = isset($options['title']) ? $options['title'] . ' | ' . $vars['store']['name'] : $vars['store']['name'];

        $this->set($vars + [
            'pageTitle' => $title,
            'metaDescription' => $options['description'] ?? null,
            'canonical' => $noindex ? null : $this->canonical(),
            'noindex' => $noindex,
            'sample' => (bool)($options['sample'] ?? false),
            'adminBar' => $options['adminBar'] ?? null,
            'cssEntry' => '../storefront/layouts/' . $layout->code . '/styles/layout.scss',
            'extraCss' => sprintf('.sf-brand img{width:%dpx;max-width:100%%}', max(40, min(400, $logoWidth))),
            'cspNonce' => $nonce,
            'bodyClass' => $bodyClass,
            'currentPath' => $this->request->getPath(),
        ]);
        $this->viewBuilder()
            ->setClassName(StorefrontView::class)
            ->setOption('layoutDir', $layout->directory)
            ->setLayout('default')
            ->setTemplatePath('Storefront')
            ->setTemplate($template);

        $frame = ($options['frame'] ?? 'none') === 'self' ? 'self' : 'none';
        $csp = $this->csp($nonce, $frame, $page->storage->imageOrigins(), $options['frames'] ?? []);
        $response = $this->render()
            ->withStatus((int)($options['status'] ?? 200))
            ->withHeader('Content-Security-Policy', $csp)
            ->withHeader('X-Frame-Options', $frame === 'self' ? 'SAMEORIGIN' : 'DENY')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Cache-Control', ($options['cache'] ?? 'no-cache'));
        if ($noindex) {
            $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        if (isset($options['retryAfter'])) {
            $response = $response->withHeader('Retry-After', (string)$options['retryAfter']);
        }

        return $this->response = $response;
    }

    /**
     * Live page for customers; signed-in admins may see the store in maintenance (with a bar).
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param string $template Template for an open store.
     * @param array<string, mixed> $options Options.
     * @return \Cake\Http\Response
     */
    protected function renderLive(StorefrontPage $page, string $template, array $options = []): Response
    {
        TenantContextHolder::require();
        $design = $page->designs->live();
        $maintenance = $page->settings->get('storefront', 'status') === 'maintenance';
        if ($maintenance) {
            $staff = $page->viewer->identify($this->request);
            if ($staff === null) {
                return $this->renderPage($page, $design, 'maintenance', [
                    'status' => 503,
                    'retryAfter' => 3600,
                    'noindex' => true,
                    'cache' => 'no-store',
                    'title' => 'Back soon',
                ]);
            }
            $options['adminBar'] = [
                'text' => 'Maintenance mode: customers see the maintenance page. '
                    . 'You see the store because you are signed in.',
                'link' => '/admin/settings/storefront',
                'link_label' => 'Storefront settings',
            ];
            $options['noindex'] = true;
            $options['cache'] = 'no-store';
        }

        return $this->renderPage($page, $design, $template, $options);
    }

    /**
     * @return string
     */
    private function canonical(): string
    {
        $tenant = TenantContextHolder::require();
        $host = $tenant->primaryHost ?? $tenant->host ?? $this->request->host();
        $scheme = $this->request->is('https') ? 'https' : 'http';

        return $scheme . '://' . $host . $this->request->getPath();
    }

    /**
     * @param string $nonce Nonce for the inline theme style block.
     * @param string $frame none|self
     * @param list<string> $imageOrigins The store's own S3 / CDN origins (P5-D8).
     * @param list<string> $frameSources Origins this page may embed (e.g. Google Maps on /stores).
     * @return string
     */
    private function csp(string $nonce, string $frame, array $imageOrigins, array $frameSources): string
    {
        $images = array_merge(["'self'", 'data:'], $imageOrigins);
        $scripts = ["'self'"];
        $styles = ["'self'", "'nonce-{$nonce}'"];
        $dev = Configure::read('debug') ? Configure::read('Vite.devServerUrl') : null;
        if (is_string($dev) && $dev !== '') {
            $scripts[] = rtrim($dev, '/');
            $styles[] = rtrim($dev, '/');
        }

        return implode('; ', [
            "default-src 'self'",
            'img-src ' . implode(' ', $images),
            'script-src ' . implode(' ', $scripts),
            'style-src ' . implode(' ', $styles),
            "font-src 'self'",
            "connect-src 'self'",
            'frame-src ' . ($frameSources === [] ? "'none'" : implode(' ', $frameSources)),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors '" . $frame . "'",
        ]);
    }
}
