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
 * "Try-on" previews for choosing a layout and theme (Phase 05, plan §1a).
 *
 * GET /__design/preview?layout=<code>&theme=platform:<code>|store:<uuid>|draft[&page=home|not_found]
 *
 * Staff only (design.view). Renders the store's own name, logo and address with sample content,
 * in the requested layout + theme. Reads only: the draft is never changed. Embeddable by the
 * store's own admin (frame-ancestors 'self'); never indexed or cached.
 */
class DesignPreviewController extends StorefrontController
{
    /**
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @return \Cake\Http\Response
     */
    public function view(StorefrontPage $page): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $staff = $page->viewer->identify($this->request);
        if ($staff === null) {
            throw new UnauthorizedException('Sign in to the store admin to see previews.');
        }
        if (!StaffViewer::can($staff, Permission::DESIGN_VIEW)) {
            throw new ForbiddenException('Your role cannot view the store design.');
        }
        $layout = $this->request->getQuery('layout');
        $theme = $this->request->getQuery('theme');
        // Unsaved colors from the theme editor (JSON object of tokens; validated like any save).
        $raw = $this->request->getQuery('tokens');
        $tokens = is_string($raw) && strlen($raw) <= 4096 ? json_decode($raw, true) : [];
        $design = is_string($layout) && preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $layout) && is_array($tokens)
            ? $page->designs->combination($layout, $theme, $tokens)
            : null;
        if ($design === null) {
            throw new NotFoundException('This layout and theme combination is not available.');
        }
        $template = $this->request->getQuery('page') === 'not_found' ? 'not_found' : 'home';

        return $this->renderPage($page, $design, $template, [
            'noindex' => true,
            'cache' => 'no-store',
            'sample' => true,
            'frame' => 'self',
        ]);
    }
}
