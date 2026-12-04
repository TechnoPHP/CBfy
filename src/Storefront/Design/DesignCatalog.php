<?php
declare(strict_types=1);

namespace App\Storefront\Design;

/**
 * The platform's layouts and themes (Phase 05, decision P5-D2).
 *
 * Today they are files shipped with the app (FileDesignCatalog). Callers depend on this interface
 * so the source can move later (e.g. themes managed by platform staff) without changing them.
 */
interface DesignCatalog
{
    public const DEFAULT_LAYOUT = 'classic';
    public const DEFAULT_THEME = 'daylight';

    /**
     * @return array<string, \App\Storefront\Design\LayoutDefinition> code => layout (sorted by name)
     */
    public function layouts(): array;

    /**
     * @param string $code Code.
     * @return \App\Storefront\Design\LayoutDefinition|null
     */
    public function layout(string $code): ?LayoutDefinition;

    /**
     * Shared platform themes plus every layout's own themes.
     *
     * @return array<string, \App\Storefront\Design\ThemeDefinition> code => theme
     */
    public function themes(): array;

    /**
     * @param string $code Code.
     * @return \App\Storefront\Design\ThemeDefinition|null
     */
    public function theme(string $code): ?ThemeDefinition;

    /**
     * Platform themes a layout accepts (its allow list, plus its own themes).
     *
     * @param \App\Storefront\Design\LayoutDefinition $layout Layout.
     * @return array<string, \App\Storefront\Design\ThemeDefinition>
     */
    public function themesFor(LayoutDefinition $layout): array;

    /**
     * Whether a layout accepts a platform theme code (also used for a custom theme's base theme).
     *
     * @param \App\Storefront\Design\LayoutDefinition $layout Layout.
     * @param string $themeCode Platform theme code.
     * @return bool
     */
    public function layoutAccepts(LayoutDefinition $layout, string $themeCode): bool;

    /**
     * Problems found while loading (invalid manifests are skipped, not offered).
     *
     * @return list<string>
     */
    public function problems(): array;
}
