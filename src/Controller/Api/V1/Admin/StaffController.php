<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Service\Auth\StaffAccountService;
use Cake\Http\Response;

/**
 * Store admins: /api/v1/admin/staff. Super Admin (Owner) only: staff.view / staff.manage are
 * reserved permissions (decision P3-D5). Business rules live in StaffAccountService.
 */
class StaffController extends AuthenticatedApiController
{
    /**
     * GET /staff?status=&role=&q=&page=&per_page=
     *
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function index(StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['get']);
        [$page, $perPage] = $this->paging();
        $result = $staff->list((array)$this->request->getQueryParams(), $page, $perPage);

        return $this->respondPage($result['items'], $result['total'], $page, $perPage);
    }

    /**
     * POST /staff {email, name, role_code} -> 201 (invitation emailed).
     *
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function add(StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['post']);
        $user = $staff->invite(
            $this->staffActor(),
            $this->input('email'),
            $this->input('name'),
            $this->input('role_code'),
        );

        return $this->respond($user, 201);
    }

    /**
     * PATCH /staff/{uuid} {role_code?, status?}
     *
     * @param string $uuid Store admin.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function edit(string $uuid, StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['patch']);
        $changes = array_intersect_key((array)$this->request->getData(), ['role_code' => true, 'status' => true]);

        return $this->respond($staff->update($this->staffActor(), $uuid, $changes));
    }

    /**
     * POST /staff/{uuid}/resend-invitation
     *
     * @param string $uuid Store admin.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function resendInvitation(string $uuid, StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($staff->resendInvitation($this->staffActor(), $uuid));
    }
}
