<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Auth\Actor;
use App\Controller\Api\V1\ApiController;
use App\Service\Auth\StaffAccountService;
use App\Tenancy\TenantScope;
use Cake\Http\Response;

/**
 * Platform super admin -> store admins of any store (decision P3-D5; interim design P3-D7).
 *
 * /api/internal/v1/tenants/{uuid}/staff[...]: platform host only (roles: RolesController), HMAC-signed, no
 * cookies. Every call must carry X-Platform-Actor (the Onboarding user id), which the signature
 * covers and which is recorded as the audit actor `platform:<id>`. The work runs inside
 * TenantScope for that tenant, with the SAME rules as the store's own admin API
 * (StaffAccountService), e.g. the last Super Admin is protected.
 *
 * Kept self-contained so it can be replaced when the platform super admin flow changes (P3-D7).
 */
class StaffController extends ApiController
{
    use PlatformActorTrait;

    /**
     * GET /tenants/{uuid}/staff?status=&role=&q=
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function index(string $uuid, TenantScope $scope, StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['get']);
        $this->actor();
        $filters = (array)$this->request->getQueryParams();
        $result = $scope->run($uuid, fn() => $staff->list($filters, 1, 100));

        return $this->respond($result['items'], 200, ['total' => $result['total']]);
    }

    /**
     * POST /tenants/{uuid}/staff {email, name, role_code}
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function add(string $uuid, TenantScope $scope, StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['post']);
        $actor = $this->actor();
        $data = (array)$this->request->getData();
        $user = $scope->run($uuid, fn() => $staff->invite(
            $actor,
            $data['email'] ?? null,
            $data['name'] ?? null,
            $data['role_code'] ?? null,
        ));

        return $this->respond($user, 201);
    }

    /**
     * PATCH /tenants/{uuid}/staff/{staffUuid} {role_code?, status?}
     *
     * @param string $uuid Tenant uuid.
     * @param string $staffUuid Store admin.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function edit(string $uuid, string $staffUuid, TenantScope $scope, StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['patch']);
        $actor = $this->actor();
        $changes = array_intersect_key((array)$this->request->getData(), ['role_code' => true, 'status' => true]);

        return $this->respond($scope->run($uuid, fn() => $staff->update($actor, $staffUuid, $changes)));
    }

    /**
     * POST /tenants/{uuid}/staff/{staffUuid}/resend-invitation
     *
     * @param string $uuid Tenant uuid.
     * @param string $staffUuid Store admin.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function resendInvitation(
        string $uuid,
        string $staffUuid,
        TenantScope $scope,
        StaffAccountService $staff,
    ): Response {
        $this->request->allowMethod(['post']);
        $actor = $this->actor();

        return $this->respond($scope->run($uuid, fn() => $staff->resendInvitation($actor, $staffUuid)));
    }

    /**
     * @return \App\Auth\Actor
     */
    private function actor(): Actor
    {
        return $this->platformActor();
    }
}
