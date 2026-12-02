<?php
declare(strict_types=1);

namespace App\Http;

use Cake\Http\Response;
use Cake\Http\ServerRequest;

/**
 * Builds responses in the standard API envelope (docs/API_STANDARDS.md).
 *
 * Success: {"data": ..., "meta": {"request_id": "...", ...}}
 * Error:   {"error": {"code": "...", "message": "...", "details": {...}, "request_id": "..."}}
 */
final class ApiResponse
{
    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * @param mixed $data Payload (must be JSON-serialisable and client-safe).
     * @param string|null $requestId Correlation id.
     * @param array<string, mixed> $meta Extra meta (e.g. pagination).
     * @return array<string, mixed>
     */
    public static function successBody(mixed $data, ?string $requestId, array $meta = []): array
    {
        return ['data' => $data, 'meta' => ['request_id' => $requestId] + $meta];
    }

    /**
     * @param string $code ErrorCode constant.
     * @param string $message Client-safe message.
     * @param string|null $requestId Correlation id.
     * @param array<string, mixed> $details Client-safe details.
     * @param array<string, mixed>|null $debug Debug info (debug mode only).
     * @return array<string, mixed>
     */
    public static function errorBody(
        string $code,
        string $message,
        ?string $requestId,
        array $details = [],
        ?array $debug = null,
    ): array {
        $error = [
            'code' => $code,
            'message' => $message,
            'details' => (object)$details,
            'request_id' => $requestId,
        ];
        if ($debug !== null) {
            $error['debug'] = $debug;
        }

        return ['error' => $error];
    }

    /**
     * @param \Cake\Http\Response $response Base response.
     * @param array<string, mixed> $body Envelope body.
     * @param int $status HTTP status.
     * @return \Cake\Http\Response
     */
    public static function json(Response $response, array $body, int $status): Response
    {
        return $response
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withStringBody(json_encode($body, self::JSON_FLAGS));
    }

    /**
     * Is api request.
     *
     * @param \Cake\Http\ServerRequest $request Request.
     * @return bool
     */
    public static function isApiRequest(ServerRequest $request): bool
    {
        $path = $request->getUri()->getPath();

        return $path === '/api' || str_starts_with($path, '/api/');
    }

    /**
     * Request id.
     *
     * @param \Cake\Http\ServerRequest $request Request.
     * @return string|null
     */
    public static function requestId(ServerRequest $request): ?string
    {
        $id = $request->getAttribute('requestId');

        return is_string($id) ? $id : null;
    }
}
