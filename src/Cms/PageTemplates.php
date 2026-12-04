<?php
declare(strict_types=1);

namespace App\Cms;

/**
 * Page templates (Phase 06, plan §5): how the frame around a page's content looks. Shared by
 * every layout (rendered by storefront/shared/templates/Storefront/page.php, which a layout may
 * override).
 */
final class PageTemplates
{
    public const DEFAULT = 'default';

    public const OPTIONS = [
        'default' => 'Standard: page title above the content',
        'full_width' => 'Full width: no page title, sections may go edge to edge',
        'landing' => 'Landing page: no menus or footer links',
    ];

    /**
     * @param mixed $code Code.
     * @return bool
     */
    public static function valid(mixed $code): bool
    {
        return is_string($code) && array_key_exists($code, self::OPTIONS);
    }
}
