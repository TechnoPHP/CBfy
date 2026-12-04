<?php
declare(strict_types=1);

/**
 * Routes.
 *
 * Conventions (docs/API_STANDARDS.md):
 * - JSON APIs live under /api/v{n}, controllers in src/Controller/Api/V{n}/.
 *   Breaking changes require a new version; old versions keep working until retired.
 * - Every route is explicit. No fallbacks() (they expose every controller/action).
 * - CSRF protection (double submit: csrfToken cookie + X-CSRF-Token header) applies to the
 *   web scope and, since Phase 03 (cookie sessions, decision P3-D1), to /api/v1. The signed
 *   internal API (/api/internal) uses no cookies and is not CSRF-protected.
 */

use App\Auth\AuthServiceProvider;
use App\Auth\Permission;
use App\Auth\Realm;
use App\Middleware\PlatformHostOnlyMiddleware;
use App\Middleware\RequestSignatureMiddleware;
use App\Middleware\RequireIdentityMiddleware;
use App\Middleware\TenantHostOnlyMiddleware;
use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Middleware\RequestAuthorizationMiddleware;
use Cake\Core\Configure;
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
            // Phase 03: the API is cookie-session authenticated, so unsafe methods need the
            // X-CSRF-Token header matching the csrfToken cookie (double submit).
            $v1->applyMiddleware('csrf');

            // Methods are enforced in the action (allowMethod) so a wrong verb gets
            // 405 + Allow header instead of a misleading 404.
            $v1->connect('/health/live', ['controller' => 'Health', 'action' => 'live'], ['_name' => 'api.v1.health.live']);
            $v1->connect('/health/ready', ['controller' => 'Health', 'action' => 'ready'], ['_name' => 'api.v1.health.ready']);
            // Store served at this host (tenant hosts only; 404 on the platform host).
            $v1->connect('/tenant', ['controller' => 'Tenant', 'action' => 'view'], ['_name' => 'api.v1.tenant']);

            /*
             * Store admins (staff realm ONLY: STAFFSESSID, staff_sessions; decision P3-D6).
             * Every route declares `_permission` (deny by default; enforced by a test):
             * a permission code, Permission::AUTHENTICATED or Permission::PUBLIC.
             */
            $v1->prefix('Admin', ['path' => '/admin'], function (RouteBuilder $admin): void {
                $staff = new AuthServiceProvider(Realm::Staff);
                $admin->registerMiddleware('staffTenantOnly', new TenantHostOnlyMiddleware());
                $admin->registerMiddleware('staffAuthentication', new AuthenticationMiddleware($staff));
                $admin->registerMiddleware('staffRequireIdentity', new RequireIdentityMiddleware());
                $admin->registerMiddleware('staffAuthorization', new AuthorizationMiddleware($staff, [
                    'requireAuthorizationCheck' => true,
                ]));
                $admin->registerMiddleware('staffRequestAuthorization', new RequestAuthorizationMiddleware());
                $admin->applyMiddleware(
                    'staffTenantOnly',
                    'staffAuthentication',
                    'staffRequireIdentity',
                    'staffAuthorization',
                    'staffRequestAuthorization',
                );

                $public = Permission::PUBLIC;
                $signedIn = Permission::AUTHENTICATED;
                $admin->connect('/auth/login', ['controller' => 'Auth', 'action' => 'login', '_permission' => $public]);
                $admin->connect('/auth/logout', ['controller' => 'Auth', 'action' => 'logout', '_permission' => $signedIn]);
                $admin->connect('/auth/me', ['controller' => 'Auth', 'action' => 'me', '_permission' => $signedIn]);
                $admin->connect(
                    '/auth/password/forgot',
                    ['controller' => 'Auth', 'action' => 'forgotPassword', '_permission' => $public],
                );
                $admin->connect(
                    '/auth/password/reset',
                    ['controller' => 'Auth', 'action' => 'resetPassword', '_permission' => $public],
                );
                $admin->connect(
                    '/auth/password/change',
                    ['controller' => 'Auth', 'action' => 'changePassword', '_permission' => Permission::ACCOUNT_SELF],
                );
                $admin->connect(
                    '/auth/invitation/accept',
                    ['controller' => 'Auth', 'action' => 'acceptInvitation', '_permission' => $public],
                );

                // Store-admin management: Super Admin (Owner) only (reserved permissions, P3-D5).
                $admin->connect(
                    '/staff',
                    ['controller' => 'Staff', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::STAFF_VIEW],
                );
                $admin->connect(
                    '/staff',
                    ['controller' => 'Staff', 'action' => 'add', '_method' => 'POST', '_permission' => Permission::STAFF_MANAGE],
                );
                $admin->connect(
                    '/staff/{uuid}',
                    ['controller' => 'Staff', 'action' => 'edit', '_permission' => Permission::STAFF_MANAGE],
                    ['pass' => ['uuid'], 'uuid' => '[0-9a-f-]{36}'],
                );
                $admin->connect(
                    '/staff/{uuid}/resend-invitation',
                    ['controller' => 'Staff', 'action' => 'resendInvitation', '_permission' => Permission::STAFF_MANAGE],
                    ['pass' => ['uuid'], 'uuid' => '[0-9a-f-]{36}'],
                );
                // Role management (Addenda A/B): Super Admin only (roles.* are reserved, P3-D10).
                $roleCode = ['pass' => ['code'], 'code' => '[a-z0-9_]{1,50}'];
                $admin->connect(
                    '/roles',
                    ['controller' => 'Roles', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::ROLES_VIEW],
                );
                $admin->connect(
                    '/roles',
                    ['controller' => 'Roles', 'action' => 'add', '_method' => 'POST', '_permission' => Permission::ROLES_MANAGE],
                );
                $admin->connect(
                    '/roles/{code}',
                    ['controller' => 'Roles', 'action' => 'edit', '_method' => 'PATCH', '_permission' => Permission::ROLES_MANAGE],
                    $roleCode,
                );
                $admin->connect(
                    '/roles/{code}',
                    ['controller' => 'Roles', 'action' => 'delete', '_method' => 'DELETE', '_permission' => Permission::ROLES_MANAGE],
                    $roleCode,
                );
                $admin->connect(
                    '/permissions',
                    ['controller' => 'Roles', 'action' => 'permissions', '_permission' => Permission::ROLES_VIEW],
                );

                // Phase 04: dashboard, store settings, addresses, integrations.
                $admin->connect('/dashboard', ['controller' => 'Dashboard', 'action' => 'index', '_permission' => $signedIn]);
                $admin->connect(
                    '/settings',
                    ['controller' => 'Settings', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::SETTINGS_VIEW],
                );
                $admin->connect(
                    '/settings',
                    ['controller' => 'Settings', 'action' => 'update', '_method' => 'PATCH', '_permission' => Permission::SETTINGS_MANAGE],
                );
                $admin->connect(
                    '/settings/history',
                    ['controller' => 'Settings', 'action' => 'history', '_permission' => Permission::SETTINGS_VIEW],
                );
                $admin->connect(
                    '/settings/addresses',
                    ['controller' => 'Addresses', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::SETTINGS_VIEW],
                );
                $admin->connect(
                    '/settings/addresses',
                    ['controller' => 'Addresses', 'action' => 'add', '_method' => 'POST', '_permission' => Permission::SETTINGS_MANAGE],
                );
                $addressId = ['pass' => ['id'], 'id' => '[0-9]{1,10}'];
                $admin->connect(
                    '/settings/addresses/{id}',
                    ['controller' => 'Addresses', 'action' => 'edit', '_method' => 'PATCH', '_permission' => Permission::SETTINGS_MANAGE],
                    $addressId,
                );
                $admin->connect(
                    '/settings/addresses/{id}',
                    ['controller' => 'Addresses', 'action' => 'delete', '_method' => 'DELETE', '_permission' => Permission::SETTINGS_MANAGE],
                    $addressId,
                );
                $integration = ['pass' => ['code'], 'code' => '[a-z0-9_]{1,50}'];
                $admin->connect(
                    '/integrations',
                    ['controller' => 'Integrations', 'action' => 'index', '_permission' => Permission::INTEGRATIONS_VIEW],
                );
                $admin->connect(
                    '/integrations/{code}',
                    ['controller' => 'Integrations', 'action' => 'view', '_method' => 'GET', '_permission' => Permission::INTEGRATIONS_VIEW],
                    $integration,
                );
                $admin->connect(
                    '/integrations/{code}',
                    ['controller' => 'Integrations', 'action' => 'update', '_method' => 'PUT', '_permission' => Permission::INTEGRATIONS_MANAGE],
                    $integration,
                );
                $admin->connect(
                    '/integrations/{code}/test',
                    ['controller' => 'Integrations', 'action' => 'test', '_permission' => Permission::INTEGRATIONS_MANAGE],
                    $integration,
                );
                $admin->connect(
                    '/integrations/{code}/credential',
                    ['controller' => 'Integrations', 'action' => 'removeCredential', '_permission' => Permission::INTEGRATIONS_MANAGE],
                    $integration,
                );
                // Phase 05: storefront design (layouts, themes, draft, publish, history, images).
                $admin->connect('/design', ['controller' => 'Design', 'action' => 'index', '_permission' => Permission::DESIGN_VIEW]);
                $admin->connect(
                    '/design/draft',
                    ['controller' => 'Design', 'action' => 'draft', '_method' => 'GET', '_permission' => Permission::DESIGN_VIEW],
                );
                $admin->connect(
                    '/design/draft',
                    ['controller' => 'Design', 'action' => 'saveDraft', '_method' => 'PUT', '_permission' => Permission::DESIGN_MANAGE],
                );
                $admin->connect(
                    '/design/draft',
                    ['controller' => 'Design', 'action' => 'discardDraft', '_method' => 'DELETE', '_permission' => Permission::DESIGN_MANAGE],
                );
                $admin->connect(
                    '/design/publish',
                    ['controller' => 'Design', 'action' => 'publish', '_permission' => Permission::DESIGN_PUBLISH],
                );
                $admin->connect(
                    '/design/history',
                    ['controller' => 'Design', 'action' => 'history', '_permission' => Permission::DESIGN_VIEW],
                );
                $admin->connect(
                    '/design/history/{version}/rollback',
                    ['controller' => 'Design', 'action' => 'rollback', '_permission' => Permission::DESIGN_PUBLISH],
                    ['pass' => ['version'], 'version' => '[0-9]{1,9}'],
                );
                $admin->connect(
                    '/design/themes',
                    ['controller' => 'StoreThemes', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::DESIGN_VIEW],
                );
                $admin->connect(
                    '/design/themes',
                    ['controller' => 'StoreThemes', 'action' => 'add', '_method' => 'POST', '_permission' => Permission::DESIGN_MANAGE],
                );
                $storeTheme = ['pass' => ['uuid'], 'uuid' => '[0-9a-f-]{36}'];
                $admin->connect(
                    '/design/themes/{uuid}',
                    ['controller' => 'StoreThemes', 'action' => 'edit', '_method' => 'PATCH', '_permission' => Permission::DESIGN_MANAGE],
                    $storeTheme,
                );
                $admin->connect(
                    '/design/themes/{uuid}',
                    ['controller' => 'StoreThemes', 'action' => 'delete', '_method' => 'DELETE', '_permission' => Permission::DESIGN_MANAGE],
                    $storeTheme,
                );
                $admin->connect(
                    '/design/assets',
                    ['controller' => 'StorefrontAssets', 'action' => 'index', '_method' => 'GET', '_permission' => Permission::DESIGN_VIEW],
                );
                $admin->connect(
                    '/design/assets',
                    ['controller' => 'StorefrontAssets', 'action' => 'add', '_method' => 'POST', '_permission' => Permission::DESIGN_MANAGE],
                );
                $admin->connect(
                    '/design/assets/{id}',
                    ['controller' => 'StorefrontAssets', 'action' => 'delete', '_method' => 'DELETE', '_permission' => Permission::DESIGN_MANAGE],
                    ['pass' => ['id'], 'id' => '[0-9]{1,10}'],
                );
                $admin->connect(
                    '/audit-events',
                    ['controller' => 'AuditEvents', 'action' => 'index', '_permission' => Permission::AUDIT_VIEW],
                );
            });

            /*
             * Customers (customer realm ONLY: CUSTSESSID, customer_sessions; decision P3-D6).
             * APIs only in Phase 03 (decision P3-D4).
             */
            $v1->prefix('Customer', ['path' => '/customer'], function (RouteBuilder $customer): void {
                $customers = new AuthServiceProvider(Realm::Customer);
                $customer->registerMiddleware('customerTenantOnly', new TenantHostOnlyMiddleware());
                $customer->registerMiddleware('customerAuthentication', new AuthenticationMiddleware($customers));
                $customer->registerMiddleware('customerRequireIdentity', new RequireIdentityMiddleware());
                $customer->applyMiddleware('customerTenantOnly', 'customerAuthentication', 'customerRequireIdentity');

                $public = Permission::PUBLIC;
                $signedIn = Permission::AUTHENTICATED;
                foreach (
                    [
                        ['/auth/register', 'register', $public],
                        ['/auth/verify-email', 'verifyEmail', $public],
                        ['/auth/resend-verification', 'resendVerification', $public],
                        ['/auth/login', 'login', $public],
                        ['/auth/logout', 'logout', $signedIn],
                        ['/auth/me', 'me', $signedIn],
                        ['/auth/password/forgot', 'forgotPassword', $public],
                        ['/auth/password/reset', 'resetPassword', $public],
                    ] as [$path, $action, $permission]
                ) {
                    $customer->connect($path, ['controller' => 'Auth', 'action' => $action, '_permission' => $permission]);
                }
            });
        });

        /*
         * Internal server-to-server API (Onboarding -> ecommerce). Platform host only,
         * HMAC-signed (docs/REGISTRY_CONTRACT.md). Not CSRF-protected: no cookies involved.
         */
        $api->prefix('Internal', ['path' => '/internal'], function (RouteBuilder $internal): void {
            $internal->registerMiddleware('platformHostOnly', new PlatformHostOnlyMiddleware());
            $internal->registerMiddleware('signed', new RequestSignatureMiddleware(
                (string)Configure::read('Tenancy.registryPushKeys', ''),
                (int)Configure::read('Tenancy.signatureWindow', 300),
            ));
            $internal->applyMiddleware('platformHostOnly', 'signed');
            $internal->prefix('V1', ['path' => '/v1'], function (RouteBuilder $v1): void {
                $v1->connect(
                    '/tenants/{uuid}',
                    ['controller' => 'Tenants', 'action' => 'put'],
                    ['_name' => 'api.internal.v1.tenants.put', 'pass' => ['uuid'], 'uuid' => '[A-Za-z0-9-]{1,50}'],
                );
                $v1->connect(
                    '/tenants/{uuid}/setup',
                    ['controller' => 'Tenants', 'action' => 'setup'],
                    ['_name' => 'api.internal.v1.tenants.setup', 'pass' => ['uuid'], 'uuid' => '[A-Za-z0-9-]{1,50}'],
                );

                // Phase 03 §8a: platform super admin manages any store's admins (X-Platform-Actor
                // required and signed). Interim design (P3-D7).
                $tenant = ['uuid' => '[A-Za-z0-9-]{1,50}'];
                $staffUuid = ['staffUuid' => '[0-9a-f-]{36}'];
                $v1->connect(
                    '/tenants/{uuid}/staff',
                    ['controller' => 'Staff', 'action' => 'index', '_method' => 'GET'],
                    ['pass' => ['uuid']] + $tenant,
                );
                $v1->connect(
                    '/tenants/{uuid}/staff',
                    ['controller' => 'Staff', 'action' => 'add', '_method' => 'POST'],
                    ['pass' => ['uuid']] + $tenant,
                );
                $v1->connect(
                    '/tenants/{uuid}/staff/{staffUuid}',
                    ['controller' => 'Staff', 'action' => 'edit'],
                    ['pass' => ['uuid', 'staffUuid']] + $tenant + $staffUuid,
                );
                $v1->connect(
                    '/tenants/{uuid}/staff/{staffUuid}/resend-invitation',
                    ['controller' => 'Staff', 'action' => 'resendInvitation'],
                    ['pass' => ['uuid', 'staffUuid']] + $tenant + $staffUuid,
                );
                // Addendum A (P3-D11): roles of any store, same rules as the store's own API.
                $code = ['code' => '[a-z0-9_]{1,50}'];
                $v1->connect(
                    '/tenants/{uuid}/roles',
                    ['controller' => 'Roles', 'action' => 'index', '_method' => 'GET'],
                    ['pass' => ['uuid']] + $tenant,
                );
                $v1->connect(
                    '/tenants/{uuid}/roles',
                    ['controller' => 'Roles', 'action' => 'add', '_method' => 'POST'],
                    ['pass' => ['uuid']] + $tenant,
                );
                $v1->connect(
                    '/tenants/{uuid}/roles/{code}',
                    ['controller' => 'Roles', 'action' => 'edit', '_method' => 'PATCH'],
                    ['pass' => ['uuid', 'code']] + $tenant + $code,
                );
                $v1->connect(
                    '/tenants/{uuid}/roles/{code}',
                    ['controller' => 'Roles', 'action' => 'delete', '_method' => 'DELETE'],
                    ['pass' => ['uuid', 'code']] + $tenant + $code,
                );
                $v1->connect(
                    '/tenants/{uuid}/permissions',
                    ['controller' => 'Roles', 'action' => 'permissions'],
                    ['pass' => ['uuid']] + $tenant,
                );
            });
        });
    });

    /*
     * Web (HTML) routes.
     */
    $routes->scope('/', function (RouteBuilder $builder): void {
        $builder->applyMiddleware('csrf');

        // Store administration React SPA shell. Client-side router owns /admin/*.
        $builder->connect('/admin', ['controller' => 'Spa', 'action' => 'admin'], ['_name' => 'admin.spa']);
        $builder->connect('/admin/*', ['controller' => 'Spa', 'action' => 'admin']);

        // Phase 05: public storefront (server-rendered, decision P5-D1). Store hosts only.
        $builder->connect('/', ['prefix' => 'Storefront', 'controller' => 'Home', 'action' => 'index'], ['_name' => 'storefront.home']);
        // Staff-only layout + theme "try-on" previews for the design editor (plan §1a).
        $builder->connect(
            '/__design/preview',
            ['prefix' => 'Storefront', 'controller' => 'DesignPreview', 'action' => 'view'],
            ['_name' => 'storefront.design_preview'],
        );
        // Phase 05 Addendum A: "Our stores" locator page (404 when no location is in the locator).
        $builder->connect('/stores', ['prefix' => 'Storefront', 'controller' => 'Locations', 'action' => 'index'], ['_name' => 'storefront.stores']);
        // Last: every other path on a store host gets the layout's 404 page (unknown /api
        // paths still get the JSON 404). Not a fallbacks() route: it always renders 404.
        $builder->connect('/*', ['prefix' => 'Storefront', 'controller' => 'Home', 'action' => 'notFound']);
    });
};
