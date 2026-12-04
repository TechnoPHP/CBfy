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
     * Render one page-builder widget (Phase 06): the active layout's override
     * (templates/element/widget/<type>.php) when it has one, otherwise the widget's own template
     * (storefront/widgets/<type>/template.php, a path from WidgetRegistry, never from a request).
     *
     * @param string $type Widget type.
     * @param string $template Widget template path.
     * @param array<string, mixed> $vars Variables (widget, settings, data, sample, ...).
     * @return string
     */
    public function widget(string $type, string $template, array $vars): string
    {
        $override = 'widget' . DS . $type;
        $layoutDir = (string)$this->getConfig('layoutDir');
        if (is_file($layoutDir . 'templates' . DS . 'element' . DS . $override . '.php')) {
            return $this->element('widget/' . $type, $vars);
        }
        if (!is_file($template)) {
            return '';
        }

        return $this->_render($template, $vars + $this->viewVars);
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
