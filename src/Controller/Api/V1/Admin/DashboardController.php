<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Settings\DashboardService;
use Cake\Http\Response;

/**
 * GET /api/v1/admin/dashboard: store summary + setup checklist (any signed-in store admin; each
 * checklist item only with the matching permission). Phase 04.
 */
class DashboardController extends AuthenticatedApiController
{
    /**
     * @param \App\Settings\DashboardService $dashboard Dashboard.
     * @return \Cake\Http\Response
     */
    public function index(DashboardService $dashboard): Response
    {
        $this->request->allowMethod(['get']);
        $identity = $this->requireIdentityData();
        $permissions = is_array($identity['permissions'] ?? null)
            ? array_values(array_map('strval', $identity['permissions']))
            : [];

        return $this->respond($dashboard->summary($permissions));
    }
}
