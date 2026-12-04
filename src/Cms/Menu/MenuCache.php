<?php
declare(strict_types=1);

namespace App\Cms\Menu;

use App\Tenancy\TenantContextHolder;
use Cake\Cache\Cache;
use Throwable;

/**
 * Cache of rendered storefront menus (Phase 06, CR-03), per store and location. Cleared when a
 * menu changes and when a page is published, unpublished, archived or restored (menu items hide
 * links to pages that aren't live). Phase 07 clears it when categories change.
 */
final class MenuCache
{
    public const CONFIG = 'storefront_menus';

    public const LOCATIONS = ['header', 'footer'];

    /**
     * @param string $location header|footer
     * @return string
     */
    public static function key(string $location): string
    {
        return str_replace('-', '', TenantContextHolder::require()->uuid) . '_' . $location;
    }

    /**
     * Clear every location of the current store. Never fails the caller.
     *
     * @return void
     */
    public static function clear(): void
    {
        try {
            foreach (self::LOCATIONS as $location) {
                Cache::delete(self::key($location), self::CONFIG);
            }
        } catch (Throwable) {
            // A stale menu heals itself when the short cache entry expires.
        }
    }
}
