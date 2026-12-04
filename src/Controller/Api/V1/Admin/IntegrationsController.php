<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use Cake\Http\Response;

/**
 * Store integrations: /api/v1/admin/integrations (Phase 04). integrations.view / .manage.
 * Responses never contain secret values: only which secrets are set.
 */
class IntegrationsController extends AuthenticatedApiController
{
    /**
     * GET /integrations
     *
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function index(IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($integrations->list(), 200, ['upcoming' => IntegrationCatalog::upcoming()]);
    }

    /**
     * GET /integrations/{code}
     *
     * @param string $code Code.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function view(string $code, IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond($integrations->get($code));
    }

    /**
     * PUT /integrations/{code} {enabled?, settings?, secrets?}
     *
     * @param string $code Code.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function update(string $code, IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['put']);
        $data = array_intersect_key((array)$this->request->getData(), [
            'enabled' => true,
            'settings' => true,
            'secrets' => true,
        ]);

        return $this->respond($integrations->save($this->staffActor(), $code, $data));
    }

    /**
     * POST /integrations/{code}/test {recipient?}
     *
     * @param string $code Code.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function test(string $code, IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['post']);

        return $this->respond($integrations->test($this->staffActor(), $code, $this->input('recipient')));
    }

    /**
     * DELETE /integrations/{code}/credential
     *
     * @param string $code Code.
     * @param \App\Settings\Integration\IntegrationService $integrations Integrations.
     * @return \Cake\Http\Response
     */
    public function removeCredential(string $code, IntegrationService $integrations): Response
    {
        $this->request->allowMethod(['delete']);

        return $this->respond($integrations->removeCredential($this->staffActor(), $code));
    }
}
