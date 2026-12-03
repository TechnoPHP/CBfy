<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Controller\Api\V1\ApiController;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Tenancy\Registry\TenantRegistryWriter;
use Cake\Http\Response;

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
}
