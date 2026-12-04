<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Auth\Permission;
use App\Storefront\StaffViewer;
use App\Storefront\StorefrontPage;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Public storefront pages (Phase 05): the home page and the layout's 404 page.
 */
class HomeController extends StorefrontController
{
    /**
     * GET / : the live design. ?preview=draft or ?preview_version=<n> only for a signed-in admin
     * whose role has design.view; otherwise those parameters are ignored.
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @return \Cake\Http\Response
     */
    public function index(StorefrontPage $page): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $draft = $this->request->getQuery('preview') === 'draft';
        $version = $this->request->getQuery('preview_version');
        if ($draft || is_string($version)) {
            $staff = $page->viewer->identify($this->request);
            if (StaffViewer::can($staff, Permission::DESIGN_VIEW)) {
                $design = $draft ? $page->designs->draft() : (ctype_digit((string)$version)
                    ? $page->designs->version((int)$version)
                    : null);
                if ($design !== null) {
                    return $this->renderPage($page, $design, 'home', [
                        'noindex' => true,
                        'cache' => 'no-store',
                        'sample' => true,
                        'frame' => 'self',
                        'adminBar' => [
                            'text' => $draft
                                ? 'Preview of your draft design: not published. Customers still see the live design.'
                                : "Preview of published version {$version}. Customers see the live design.",
                            'link' => '/admin/design',
                            'link_label' => 'Back to the design editor',
                        ],
                    ]);
                }
            }
        }

        return $this->renderLive($page, 'home', ['cache' => 'no-cache']);
    }

    /**
     * Any other path on a store host: the layout's 404 page (JSON 404 for unknown /api paths).
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @return \Cake\Http\Response
     */
    public function notFound(StorefrontPage $page): Response
    {
        $path = $this->request->getPath();
        if ($path === '/api' || str_starts_with($path, '/api/')) {
            throw new NotFoundException();
        }

        return $this->renderLive($page, 'not_found', [
            'status' => 404,
            'noindex' => true,
            'title' => 'Page not found',
        ]);
    }
}
