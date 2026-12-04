<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Settings\SettingsCatalog;
use App\Settings\SettingsService;
use App\Tenancy\TenantContextHolder;
use Cake\Http\Response;
use Cake\Log\Log;
use Throwable;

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
    public function view(SettingsService $settings): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $tenant = TenantContextHolder::require();
        // Phase 04: the store's own storefront switch (open / maintenance); public by design.
        $defaults = SettingsCatalog::definitions()['storefront'];
        $storefront = [
            'status' => $defaults['status']['default'],
            'message' => $defaults['maintenance_message']['default'],
        ];
        try {
            $values = $settings->all()['storefront'];
            $storefront = ['status' => $values['status'], 'message' => $values['maintenance_message']];
        } catch (Throwable $e) {
            Log::warning('Storefront settings unavailable; using defaults', ['cause' => $e::class]);
        }

        return $this->respond([
            'display_name' => $tenant->displayName,
            'status' => $tenant->status->value,
            'host' => $tenant->host,
            'primary_host' => $tenant->primaryHost,
            'storefront' => [
                'status' => $storefront['status'],
                'maintenance_message' => $storefront['status'] === 'maintenance' ? $storefront['message'] : null,
            ],
        ]);
    }
}
