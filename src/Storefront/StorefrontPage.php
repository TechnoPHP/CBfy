<?php
declare(strict_types=1);

namespace App\Storefront;

use App\Cms\PageService;
use App\Cms\RedirectService;
use App\Cms\Render\PageRenderer;
use App\Settings\SettingsService;
use App\Storage\TenantStorageFactory;
use App\Storefront\Design\DesignService;

/**
 * The services a storefront page needs (Phase 05), injected into storefront actions as one
 * parameter.
 */
final class StorefrontPage
{
    /**
     * @param \App\Storefront\Design\DesignService $designs Designs.
     * @param \App\Storefront\StorefrontRenderer $renderer Renderer.
     * @param \App\Storefront\StaffViewer $viewer Staff viewer.
     * @param \App\Settings\SettingsService $settings Settings.
     * @param \App\Storage\TenantStorageFactory $storage Media storage (image origins for the CSP).
     * @param \App\Cms\PageService $pages CMS pages (Phase 06).
     * @param \App\Cms\Render\PageRenderer $pageRenderer Widget data for templates (Phase 06).
     * @param \App\Cms\RedirectService $redirects Redirects (Phase 06).
     */
    public function __construct(
        public readonly DesignService $designs,
        public readonly StorefrontRenderer $renderer,
        public readonly StaffViewer $viewer,
        public readonly SettingsService $settings,
        public readonly TenantStorageFactory $storage,
        public readonly PageService $pages,
        public readonly PageRenderer $pageRenderer,
        public readonly RedirectService $redirects,
    ) {
    }
}
