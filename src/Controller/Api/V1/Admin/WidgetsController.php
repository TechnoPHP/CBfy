<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Cms\Fields\FieldValidator;
use App\Cms\PageContent;
use App\Cms\PageService;
use App\Cms\PageTemplates;
use App\Cms\Widgets\WidgetDefinition;
use App\Cms\Widgets\WidgetRegistry;
use App\Controller\Api\V1\AuthenticatedApiController;
use App\Storefront\Design\ThemeTokens;
use Cake\Http\Response;

/**
 * What the page builder needs to know: GET /api/v1/admin/widgets (Phase 06, pages.view).
 * Widget schemas and defaults, categories, section settings, page templates, theme color names,
 * pages a link can point to, and the content limits.
 */
class WidgetsController extends AuthenticatedApiController
{
    /**
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @param \App\Cms\PageService $pages Pages.
     * @return \Cake\Http\Response
     */
    public function index(WidgetRegistry $widgets, PageService $pages): Response
    {
        $tokens = ThemeTokens::definitions();
        $colors = [];
        foreach (FieldValidator::colorNames() as $name) {
            $colors[] = ['name' => $name, 'label' => (string)$tokens[$name]['label']];
        }

        return $this->respond([
            'widgets' => $widgets->toArray(),
            'categories' => WidgetDefinition::CATEGORIES,
            'section_fields' => PageContent::sectionFields(),
            'templates' => PageTemplates::OPTIONS,
            'colors' => $colors,
            'pages' => $pages->linkTargets(),
            'product_sources' => FieldValidator::PRODUCT_SOURCES,
            'limits' => [
                'sections' => PageContent::MAX_SECTIONS,
                'columns' => PageContent::MAX_COLUMNS,
                'widgets_per_column' => PageContent::MAX_WIDGETS_PER_COLUMN,
                'widgets' => PageContent::MAX_WIDGETS,
            ],
        ]);
    }
}
