<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Auth\Permission;
use App\Storefront\StaffViewer;
use App\Storefront\StorefrontPage;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\UnauthorizedException;
use Cake\Http\Response;

/**
 * Staff preview of a page's draft or one of its versions (Phase 06):
 * GET /__pages/preview/{uuid}[?version=<n>]
 *
 * Needs a staff session whose role has pages.view (401 / 403 otherwise). Never writes anything.
 * Rendered with the live design, sample products/categories, noindex + no-store, and embeddable
 * only by the store's own admin (the builder's live preview).
 */
class PagePreviewController extends StorefrontController
{
    /**
     * @param string $uuid Page uuid.
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @return \Cake\Http\Response
     */
    public function view(string $uuid, StorefrontPage $page): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $staff = $page->viewer->identify($this->request);
        if ($staff === null) {
            throw new UnauthorizedException('Sign in to the store admin to preview pages.');
        }
        if (!StaffViewer::can($staff, Permission::PAGES_VIEW)) {
            throw new ForbiddenException('Your role cannot preview pages.');
        }
        $version = $this->request->getQuery('version');
        $versionNo = is_string($version) && ctype_digit($version) ? (int)$version : null;
        $cms = $page->pages->preview($uuid, $versionNo);
        if ($cms === null) {
            throw new NotFoundException();
        }
        $label = $versionNo === null ? 'the draft' : "version {$versionNo}";

        return $this->renderCmsPage($page, $page->designs->live(), $cms, [
            'noindex' => true,
            'cache' => 'no-store',
            'sample' => true,
            'frame' => 'self',
            'adminBar' => [
                'text' => "Preview of {$label} of \"{$cms['title']}\": customers don't see it.",
                'link' => '/admin/pages/' . $cms['uuid'],
                'link_label' => 'Back to the page editor',
            ],
        ]);
    }
}
