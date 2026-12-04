<?php
declare(strict_types=1);

namespace App\View;

use RuntimeException;

/**
 * View for storefront pages (Phase 05): templates come from the active layout's folder
 * (storefront/layouts/<code>/templates/) and then from the shared storefront templates
 * (storefront/shared/templates/). Nothing else, so a layout can never pick up admin or
 * framework templates by accident.
 *
 * Option `layoutDir`: absolute path of the layout folder (from DesignCatalog, never a request).
 */
class StorefrontView extends AppView
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->addHelper('Vite');
    }

    /**
     * @param string|null $plugin Plugin (unused).
     * @param bool $cached Use cached paths.
     * @return list<string>
     */
    protected function _paths(?string $plugin = null, bool $cached = true): array
    {
        $layoutDir = $this->getConfig('layoutDir');
        if (!is_string($layoutDir) || !is_dir($layoutDir . 'templates')) {
            throw new RuntimeException('Storefront layout folder is missing.');
        }

        return [
            $layoutDir . 'templates' . DS,
            ROOT . DS . 'storefront' . DS . 'shared' . DS . 'templates' . DS,
        ];
    }
}
