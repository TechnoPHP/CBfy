<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Http\ApiResponse;
use Cake\Controller\Controller;
use Cake\Http\Response;

/**
 * Base class for all /api/v1 controllers.
 *
 * Conventions (docs/API_STANDARDS.md):
 * - Controllers stay thin: validate/parse input, call a service, return respond().
 * - Errors are thrown (ApiException or Cake HttpException) and rendered as the
 *   error envelope by App\Error\AppExceptionRenderer; never build error bodies here.
 * - Authentication/authorization hooks are added in Phase 03.
 */
abstract class ApiController extends Controller
{
    /**
     * @param mixed $data Client-safe payload.
     * @param int $status HTTP status.
     * @param array<string, mixed> $meta Extra meta (pagination etc.).
     * @return \Cake\Http\Response
     */
    protected function respond(mixed $data, int $status = 200, array $meta = []): Response
    {
        $body = ApiResponse::successBody($data, ApiResponse::requestId($this->request), $meta);

        return ApiResponse::json($this->response, $body, $status);
    }
}
