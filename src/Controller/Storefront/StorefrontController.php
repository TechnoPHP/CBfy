<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Cms\Forms\FormGuard;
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
     * @param string $template home|not_found|maintenance|stores|page
     * @param array<string, mixed> $options status, title, noindex, sample, adminBar, frame ('none'|'self'), cache,
     *   frames, landing, ogImage, cookies
     * @return \Cake\Http\Response
     */
    protected function renderPage(StorefrontPage $page, array $design, string $template, array $options = []): Response
    {
        TenantContextHolder::require();
        $layout = $page->renderer->layoutFor($design);
        $vars = $page->renderer->viewVars($design, (bool)($options['sample'] ?? false));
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
        $title = isset($options['title']) && $options['title'] !== ''
            ? $options['title'] . ' | ' . $vars['store']['name']
            : $vars['store']['name'];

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
            'landing' => (bool)($options['landing'] ?? false),
            'ogImage' => $options['ogImage'] ?? null,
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
        foreach ((array)($options['cookies'] ?? []) as $cookie) {
            $response = $response->withCookie($cookie);
        }

        return $this->response = $response;
    }

    /**
     * Render a CMS page (Phase 06): its sections and widgets inside the layout.
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param array<string, mixed> $design Design.
     * @param array<string, mixed> $cms Page (PageService: publicBySlug/publicHome/preview).
     * @param array<string, mixed> $options renderPage options, plus formState.
     * @return \Cake\Http\Response
     */
    protected function renderCmsPage(StorefrontPage $page, array $design, array $cms, array $options = []): Response
    {
        $sample = (bool)($options['sample'] ?? false);
        $built = $page->pageRenderer->build($cms['content'], [
            'timezone' => (string)$page->settings->get('regional', 'timezone'),
            'sample' => $sample,
        ]);
        $formToken = null;
        if ($built['forms']) {
            [$cookie, $isNew] = FormGuard::cookieValue($this->request);
            $formToken = FormGuard::token($cookie);
            if ($isNew) {
                $options['cookies'][] = FormGuard::cookie($cookie, $this->request->is('https'));
            }
            // A page with a form must not be cached with someone else's token.
            $options['cache'] = 'no-store';
        }
        $sent = $this->request->getQuery('sent');
        $this->set([
            'cmsPage' => [
                'uuid' => $cms['uuid'],
                'title' => $cms['title'],
                'template' => $cms['template'],
                'is_home' => $cms['is_home'],
            ],
            'cms' => $built,
            'formToken' => $formToken,
            'formState' => $options['formState'] ?? null,
            'sentWidget' => is_string($sent) ? $sent : null,
        ]);
        $featured = $page->pageRenderer->image($cms['featured_media_id'] ?? null);
        $title = $cms['seo_title'] !== '' ? $cms['seo_title'] : ($cms['is_home'] ? null : $cms['title']);

        return $this->renderPage($page, $design, 'page', $options + [
            'title' => $title,
            'description' => $cms['seo_description'] !== '' ? $cms['seo_description'] : null,
            'noindex' => (bool)$cms['noindex'],
            'frames' => $built['frames'],
            'landing' => $cms['template'] === 'landing',
            'ogImage' => $featured['url'] ?? null,
        ]);
    }

    /**
     * Live page for customers; signed-in admins may see the store in maintenance (with a bar).
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param string $template Template for an open store.
     * @param array<string, mixed> $options Options.
     * @param array<string, mixed>|null $cms A CMS page to render instead of the template (Phase 06).
     * @return \Cake\Http\Response
     */
    protected function renderLive(
        StorefrontPage $page,
        string $template,
        array $options = [],
        ?array $cms = null,
    ): Response {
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
        if ($cms !== null) {
            return $this->renderCmsPage($page, $design, $cms, $options);
        }

        return $this->renderPage($page, $design, $template, $options);
    }

    /**
     * A redirect to a store path or an https address (validated when the redirect was saved).
     *
     * @param string $to Target.
     * @param int $code 301|302
     * @return \Cake\Http\Response
     */
    protected function redirectTo(string $to, int $code): Response
    {
        $code = in_array($code, [301, 302], true) ? $code : 301;

        return $this->response = $this->response
            ->withStatus($code)
            ->withHeader('Location', $to)
            ->withHeader('Cache-Control', $code === 301 ? 'public, max-age=3600' : 'no-cache');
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
