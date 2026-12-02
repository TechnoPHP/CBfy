<?php
declare(strict_types=1);

/**
 * Routes.
 *
 * Conventions (docs/API_STANDARDS.md):
 * - JSON APIs live under /api/v{n}, controllers in src/Controller/Api/V{n}/.
 *   Breaking changes require a new version; old versions keep working until retired.
 * - Every route is explicit. No fallbacks() (they expose every controller/action).
 * - CSRF protection applies to the cookie/session-based web scope only. API scopes
 *   use token authentication from Phase 03 and are not CSRF-protected.
 */

use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    $routes->registerMiddleware('csrf', new CsrfProtectionMiddleware([
        'httponly' => true,
        'secure' => !in_array((string)env('APP_ENV', 'production'), ['development', 'test'], true),
        'samesite' => 'Lax',
    ]));

    /*
     * Versioned JSON API.
     */
    $routes->prefix('Api', ['path' => '/api'], function (RouteBuilder $api): void {
        $api->prefix('V1', ['path' => '/v1'], function (RouteBuilder $v1): void {
            // Methods are enforced in the action (allowMethod) so a wrong verb gets
            // 405 + Allow header instead of a misleading 404.
            $v1->connect('/health/live', ['controller' => 'Health', 'action' => 'live'], ['_name' => 'api.v1.health.live']);
            $v1->connect('/health/ready', ['controller' => 'Health', 'action' => 'ready'], ['_name' => 'api.v1.health.ready']);
        });
    });

    /*
     * Web (HTML) routes.
     */
    $routes->scope('/', function (RouteBuilder $builder): void {
        $builder->applyMiddleware('csrf');

        // Placeholder home (CakePHP welcome page; 404s when debug is off). The public
        // storefront replaces this in a later phase.
        $builder->connect('/', ['controller' => 'Pages', 'action' => 'display', 'home']);
        $builder->connect('/pages/*', 'Pages::display');

        // Store administration React SPA shell. Client-side router owns /admin/*.
        $builder->connect('/admin', ['controller' => 'Spa', 'action' => 'admin'], ['_name' => 'admin.spa']);
        $builder->connect('/admin/*', ['controller' => 'Spa', 'action' => 'admin']);
    });
};
