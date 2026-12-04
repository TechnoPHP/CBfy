<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Storefront\StorefrontPage;
use Cake\Http\Response;

/**
 * CMS pages on the storefront (Phase 06): /pages/<slug>.
 *
 * Only the LIVE version is ever served (latest passed go-live time). Archived pages answer 410 Gone
 * or redirect where the admin chose; a moved page's old address redirects (P6-D8).
 */
class PagesController extends StorefrontController
{
    /**
     * GET /pages/{slug}
     *
     * @param string $slug Slug.
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @return \Cake\Http\Response
     */
    public function view(string $slug, StorefrontPage $page): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $found = $page->pages->publicBySlug($slug);
        if ($found !== null && $found['state'] === 'live' && isset($found['page'])) {
            return $this->renderLive($page, 'page', ['cache' => 'no-cache'], $found['page']);
        }
        if ($found !== null && $found['state'] === 'redirect' && is_string($found['to'] ?? null)) {
            return $this->redirectTo($found['to'], 301);
        }
        if ($found !== null && $found['state'] === 'gone') {
            return $this->renderLive($page, 'not_found', [
                'status' => 410,
                'noindex' => true,
                'title' => 'Page removed',
            ]);
        }
        $redirect = $page->redirects->match($this->request->getPath());
        if ($redirect !== null) {
            return $this->redirectTo($redirect['to'], $redirect['code']);
        }

        return $this->renderLive($page, 'not_found', [
            'status' => 404,
            'noindex' => true,
            'title' => 'Page not found',
        ]);
    }
}
