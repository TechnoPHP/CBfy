<?php
declare(strict_types=1);

namespace App\Controller\Storefront;

use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use App\Storefront\StorefrontPage;
use Cake\Http\Response;

/**
 * "Our stores" page (Phase 05 Addendum A, P5-D10): the store's active locations marked for the
 * locator, with address, contacts, opening hours ("Open now" in the store's time zone) and a
 * directions link. An embedded Google map only when the store's Google Maps integration is enabled
 * with "Show a map on the storefront" (its browser key is public by design).
 */
class LocationsController extends StorefrontController
{
    public const MAP_ORIGIN = 'https://www.google.com';

    /**
     * GET /stores
     *
     * @param \App\Storefront\StorefrontPage $page Storefront services.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function index(StorefrontPage $page, IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['get', 'head']);
        if ($page->renderer->viewVars($page->designs->live())['locatorLocations'] === []) {
            return $this->renderLive($page, 'not_found', [
                'status' => 404,
                'noindex' => true,
                'title' => 'Page not found',
            ]);
        }
        $maps = $integrations->get(IntegrationCatalog::GOOGLE_MAPS);
        $mapKey = $maps['enabled'] && ($maps['settings']['storefront_map'] ?? false) === true
            ? (string)$maps['settings']['browser_key']
            : null;
        $this->set('mapKey', $mapKey);

        return $this->renderLive($page, 'stores', [
            'title' => 'Our stores',
            'description' => 'Find our shops and branches, opening hours and directions.',
            'frames' => $mapKey !== null ? [self::MAP_ORIGIN] : [],
        ]);
    }
}
