<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Controller\Api\V1\ApiController;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Service\Auth\StaffAccountService;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\Registry\TenantRegistryWriter;
use App\Tenancy\TenantMigrator;
use App\Tenancy\TenantScope;
use App\Tenancy\TenantStatus;
use Cake\Http\Response;
use Cake\Log\Log;
use Throwable;

/**
 * Internal server-to-server API used by the Onboarding app (docs/REGISTRY_CONTRACT.md).
 *
 * PUT /api/internal/v1/tenants/{uuid}
 * Platform host only (PlatformHostOnlyMiddleware) and HMAC-signed (RequestSignatureMiddleware).
 */
class TenantsController extends ApiController
{
    /**
     * Upsert a tenant's registry state.
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\Registry\TenantRegistryWriter $writer Injected.
     * @return \Cake\Http\Response
     */
    public function put(string $uuid, TenantRegistryWriter $writer): Response
    {
        $this->request->allowMethod(['put']);
        $payload = $this->request->getData();
        if (!is_array($payload) || $payload === []) {
            throw new ApiException(ErrorCode::BAD_REQUEST, 'A JSON object body is required.', 400);
        }

        return $this->respond($writer->apply($uuid, $payload));
    }

    /**
     * POST /api/internal/v1/tenants/{uuid}/setup: build the tenant database schema.
     *
     * Local replacement for Onboarding's external "tenant-setup service": runs
     * config/Migrations/Tenant with the tenant's MIGRATION account. The tenant must already be
     * registered by a push. Idempotent (already-applied migrations are skipped).
     *
     * Phase 03 (decision P3-D2): an optional body `{"owner": {"name", "email"}}` creates the
     * store's first Super Admin (Owner) as an invited account and emails a single-use link to set
     * the password. If the store already has a Super Admin nothing happens (retries are safe).
     * An owner problem never fails the setup: it is reported in `owner` and can be retried with
     * `bin/cake user invite-owner`.
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantMigrator $migrator Injected.
     * @param \App\Tenancy\TenantScope $scope Injected.
     * @param \App\Service\Auth\StaffAccountService $staff Injected.
     * @return \Cake\Http\Response
     */
    public function setup(
        string $uuid,
        TenantMigrator $migrator,
        TenantScope $scope,
        StaffAccountService $staff,
    ): Response {
        $this->request->allowMethod(['post']);
        $record = (new DatabaseTenantRegistry())->findByUuid($uuid);
        if ($record === null || $record->status === TenantStatus::Terminated) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Tenant is not registered. Push it first.', 404);
        }

        try {
            $migrator->migrate($record);
        } catch (Throwable $e) {
            Log::error('Tenant setup (migrations) failed', ['tenant_uuid' => $uuid, 'cause' => $e::class]);
            throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, 'Tenant setup failed. Retry later.', 503);
        }

        $owner = $this->request->getData('owner');
        if (!is_array($owner)) {
            return $this->respond(['result' => 'migrated', 'owner' => 'not_requested']);
        }

        return $this->respond(['result' => 'migrated', 'owner' => $this->inviteOwner($uuid, $owner, $scope, $staff)]);
    }

    /**
     * @param string $uuid Tenant uuid.
     * @param array<mixed> $owner Owner block.
     * @param \App\Tenancy\TenantScope $scope Scope.
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return string invited | exists | invalid | failed
     */
    private function inviteOwner(string $uuid, array $owner, TenantScope $scope, StaffAccountService $staff): string
    {
        try {
            $invited = $scope->runForProvisioning(
                $uuid,
                fn() => $staff->inviteOwner($owner['email'] ?? null, $owner['name'] ?? null),
            );

            return $invited === null ? 'exists' : 'invited';
        } catch (ApiException $e) {
            Log::warning('Tenant setup: owner not invited', ['tenant_uuid' => $uuid, 'code' => $e->getErrorCode()]);

            $invalid = in_array($e->getErrorCode(), [ErrorCode::VALIDATION_FAILED, ErrorCode::CONFLICT], true);

            return $invalid ? 'invalid' : 'failed';
        } catch (Throwable $e) {
            Log::error('Tenant setup: owner invitation failed', ['tenant_uuid' => $uuid, 'cause' => $e::class]);

            return 'failed';
        }
    }
}
