<?php
declare(strict_types=1);

namespace App\Test\TestCase\Routing;

use App\Auth\Permission;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;

/**
 * Every admin and customer API route declares the permission it needs (deny by default), and
 * store-admin management routes require the reserved Super Admin permissions (P3-D5).
 */
class AuthRoutesTest extends TestCase
{
    /**
     * @return array<string, array<string, mixed>> template + method => defaults
     */
    private function routes(string $prefix): array
    {
        $this->loadRoutes();
        $found = [];
        foreach (Router::routes() as $route) {
            if (str_starts_with($route->template, $prefix)) {
                $found[$route->template . ' ' . ($route->defaults['_method'] ?? '*')] = $route->defaults;
            }
        }

        return $found;
    }

    public function testEveryAdminAndCustomerRouteDeclaresAPermission(): void
    {
        $allowed = array_merge(Permission::all(), [Permission::PUBLIC, Permission::AUTHENTICATED]);
        $all = $this->routes('/api/v1/admin') + $this->routes('/api/v1/customer');
        $this->assertGreaterThan(15, count($all));
        foreach ($all as $route => $defaults) {
            $this->assertArrayHasKey('_permission', $defaults, "{$route} has no _permission");
            $this->assertContains($defaults['_permission'], $allowed, "{$route} has an unknown _permission");
        }
    }

    public function testCustomerRoutesNeverUseStaffPermissions(): void
    {
        foreach ($this->routes('/api/v1/customer') as $route => $defaults) {
            $this->assertContains($defaults['_permission'], [Permission::PUBLIC, Permission::AUTHENTICATED], $route);
        }
    }

    public function testStoreAdminManagementNeedsReservedPermissions(): void
    {
        $routes = $this->routes('/api/v1/admin');
        $expect = [
            '/api/v1/admin/staff GET' => Permission::STAFF_VIEW,
            '/api/v1/admin/staff POST' => Permission::STAFF_MANAGE,
            '/api/v1/admin/staff/{uuid} *' => Permission::STAFF_MANAGE,
            '/api/v1/admin/staff/{uuid}/resend-invitation *' => Permission::STAFF_MANAGE,
            '/api/v1/admin/roles GET' => Permission::ROLES_VIEW,
            '/api/v1/admin/roles POST' => Permission::ROLES_MANAGE,
            '/api/v1/admin/roles/{code} PATCH' => Permission::ROLES_MANAGE,
            '/api/v1/admin/roles/{code} DELETE' => Permission::ROLES_MANAGE,
            '/api/v1/admin/permissions *' => Permission::ROLES_VIEW,
            '/api/v1/admin/audit-events *' => Permission::AUDIT_VIEW,
        ];
        foreach ($expect as $route => $permission) {
            $this->assertSame($permission, $routes[$route]['_permission'] ?? null, $route);
        }
    }

    public function testPublicAdminRoutesAreOnlyTheSignInFlows(): void
    {
        $public = [];
        foreach ($this->routes('/api/v1/admin') as $route => $defaults) {
            if ($defaults['_permission'] === Permission::PUBLIC) {
                $public[] = $route;
            }
        }
        sort($public);
        $this->assertSame([
            '/api/v1/admin/auth/invitation/accept *',
            '/api/v1/admin/auth/login *',
            '/api/v1/admin/auth/password/forgot *',
            '/api/v1/admin/auth/password/reset *',
        ], $public);
    }
}
