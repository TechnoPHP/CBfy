<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Service\Auth\RoleService;
use Cake\Http\Response;

/**
 * Roles of this store: /api/v1/admin/roles and /permissions (Phase 03 Addendum A).
 * roles.view / roles.manage are reserved for the Super Admin (Owner). Rules live in RoleService.
 */
class RolesController extends AuthenticatedApiController
{
    /**
     * GET /roles: roles with permissions, type and number of store admins.
     *
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function index(RoleService $roles): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($roles->list());
    }

    /**
     * GET /permissions: the permission catalog for the role editor.
     *
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function permissions(RoleService $roles): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($roles->permissions());
    }

    /**
     * POST /roles {name, description?, permissions[]} -> 201.
     *
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function add(RoleService $roles): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($roles->create($this->staffActor(), (array)$this->request->getData()), 201);
    }

    /**
     * PATCH /roles/{code} {name?, description?, permissions?}
     *
     * @param string $code Role code.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function edit(string $code, RoleService $roles): Response
    {
        $this->request->allowMethod(['patch']);
        $data = array_intersect_key(
            (array)$this->request->getData(),
            ['name' => true, 'description' => true, 'permissions' => true],
        );

        return $this->respond($roles->update($this->staffActor(), $code, $data));
    }

    /**
     * DELETE /roles/{code}
     *
     * @param string $code Role code.
     * @param \App\Service\Auth\RoleService $roles Roles.
     * @return \Cake\Http\Response
     */
    public function delete(string $code, RoleService $roles): Response
    {
        $this->request->allowMethod(['delete']);
        $roles->delete($this->staffActor(), $code);

        return $this->respond(['deleted' => $code]);
    }
}
