<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Controller\Api\V1\ApiController;
use App\Service\Auth\RoleService;
use App\Tenancy\TenantScope;
use Cake\Http\Response;

/**
 * Platform super admin -> roles of any store (Phase 03 Addendum A, decision P3-D11; interim like
 * P3-D7). /api/internal/v1/tenants/{uuid}/roles[...] and /permissions: platform host only,
 * HMAC-signed, X-Platform-Actor required and audited. Same rules as the store's own API
 * (RoleService): Super Admin locked, reserved permissions refused, roles in use not deleted.
 */
class RolesController extends ApiController
{
    use PlatformActorTrait;

    /**
     * GET /tenants/{uuid}/roles
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function index(string $uuid, TenantScope $scope, RoleService $roles): Response
    {
        $this->request->allowMethod(['get']);
        $this->platformActor();

        return $this->respond($scope->run($uuid, fn() => $roles->list()));
    }

    /**
     * GET /tenants/{uuid}/permissions
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function permissions(string $uuid, TenantScope $scope, RoleService $roles): Response
    {
        $this->request->allowMethod(['get']);
        $this->platformActor();

        return $this->respond($scope->run($uuid, fn() => $roles->permissions()));
    }

    /**
     * POST /tenants/{uuid}/roles {name, description?, permissions[]}
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function add(string $uuid, TenantScope $scope, RoleService $roles): Response
    {
        $this->request->allowMethod(['post']);
        $actor = $this->platformActor();
        $data = (array)$this->request->getData();

        return $this->respond($scope->run($uuid, fn() => $roles->create($actor, $data)), 201);
    }

    /**
     * PATCH /tenants/{uuid}/roles/{code}
     *
     * @param string $uuid Tenant uuid.
     * @param string $code Role code.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function edit(string $uuid, string $code, TenantScope $scope, RoleService $roles): Response
    {
        $this->request->allowMethod(['patch']);
        $actor = $this->platformActor();
        $data = array_intersect_key(
            (array)$this->request->getData(),
            ['name' => true, 'description' => true, 'permissions' => true],
        );

        return $this->respond($scope->run($uuid, fn() => $roles->update($actor, $code, $data)));
    }

    /**
     * DELETE /tenants/{uuid}/roles/{code}
     *
     * @param string $uuid Tenant uuid.
     * @param string $code Role code.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function delete(string $uuid, string $code, TenantScope $scope, RoleService $roles): Response
    {
        $this->request->allowMethod(['delete']);
        $actor = $this->platformActor();
        $scope->run($uuid, fn() => $roles->delete($actor, $code));

        return $this->respond(['deleted' => $code]);
    }
}
