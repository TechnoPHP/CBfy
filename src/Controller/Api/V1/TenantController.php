<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Tenancy\TenantContextHolder;
use Cake\Http\Response;

/**
 * GET /api/v1/tenant: the store served at this host.
 *
 * Public in Phase 02 (revisited with authentication in Phase 03). Returns only display
 * name, status and primary host; never database details. 404 on the platform host.
 */
class TenantController extends ApiController
{
    /**
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $tenant = TenantContextHolder::require();

        return $this->respond([
            'display_name' => $tenant->displayName,
            'status' => $tenant->status->value,
            'host' => $tenant->host,
            'primary_host' => $tenant->primaryHost,
        ]);
    }
}
