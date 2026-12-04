<?php
declare(strict_types=1);

namespace App\Cms\Menu;

/**
 * A menu item whose children come from store data at render time (Phase 06, CR-03).
 *
 * Phase 06 ships the interface and the "Product categories" item; Phase 07 implements
 * CategoryMenuSource (active categories marked "show in menu", in catalog order, any depth).
 */
interface MenuSource
{
    /**
     * The tree this source expands into.
     *
     * @return list<array<string, mixed>> Items: label, href, children (same shape, any depth).
     */
    public function items(): array;
}
