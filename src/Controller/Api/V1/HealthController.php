<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Service\Health\HealthCheckService;
use Cake\Http\Response;

/**
 * Unauthenticated probes for load balancers and uptime monitors.
 *
 * GET /api/v1/health/live  -> 200 while the PHP application can serve requests.
 * GET /api/v1/health/ready -> 200 when dependencies are reachable, 503 otherwise.
 */
class HealthController extends ApiController
{
    /**
     * Liveness probe: the application can serve requests. Checks no dependencies.
     *
     * @return \Cake\Http\Response
     */
    public function live(): Response
    {
        $this->request->allowMethod(['get', 'head']);

        return $this->respond(['status' => 'ok']);
    }

    /**
     * Readiness probe: all registered dependency checks pass (503 otherwise).
     *
     * @param \App\Service\Health\HealthCheckService $health Injected by the DI container.
     * @return \Cake\Http\Response
     */
    public function ready(HealthCheckService $health): Response
    {
        $this->request->allowMethod(['get', 'head']);
        $report = $health->readiness();

        if ($report['status'] !== 'ok') {
            throw new ApiException(
                ErrorCode::SERVICE_UNAVAILABLE,
                'One or more dependencies are unavailable.',
                503,
                $report,
            );
        }

        return $this->respond($report);
    }
}
