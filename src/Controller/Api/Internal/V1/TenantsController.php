<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Controller\Api\V1\ApiController;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\Registry\TenantRegistryWriter;
use App\Tenancy\TenantMigrator;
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
     * registered by a push. Idempotent (already-applied migrations are skipped). Owner accounts
     * are not created here: store-admin users arrive with Phase 03; any body is ignored.
     *
     * @param string $uuid Tenant uuid.
     * @param \App\Tenancy\TenantMigrator $migrator Injected.
     * @return \Cake\Http\Response
     */
    public function setup(string $uuid, TenantMigrator $migrator): Response
    {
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

        return $this->respond(['result' => 'migrated']);
    }
}
