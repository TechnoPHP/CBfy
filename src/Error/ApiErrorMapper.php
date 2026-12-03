<?php
declare(strict_types=1);

namespace App\Error;

use Authentication\Authenticator\UnauthenticatedException;
use Authorization\Exception\Exception as AuthorizationException;
use Cake\Core\Exception\HttpErrorCodeInterface;
use Cake\Http\Exception\HttpException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Throwable;

/**
 * Converts any Throwable into a client-safe API error.
 *
 * Rules:
 * - ApiException: its own code, message and details are used.
 * - Other 4xx HttpExceptions: status-based code; the exception message is used only
 *   for Cake HttpException subclasses (developer-written), never for internal ones
 *   such as MissingRouteException whose messages describe internals.
 * - Everything else (5xx): generic message only. Exception class, message, file and
 *   line are added under "debug" ONLY when debug mode is on.
 */
final class ApiErrorMapper
{
    /**
     * @param \Throwable $exception The exception.
     * @param bool $debug Whether debug information may be exposed.
     * @return array{status: int, code: string, message: string, details: array<string, mixed>, debug: array<string, mixed>|null}
     */
    public static function map(Throwable $exception, bool $debug): array
    {
        $status = self::status($exception);
        [$code, $message] = ErrorCode::forStatus($status);
        $details = [];

        if ($exception instanceof ApiException) {
            $code = $exception->getErrorCode();
            $message = $exception->getMessage();
            $details = $exception->getDetails();
        } elseif ($exception instanceof InvalidCsrfTokenException) {
            $code = ErrorCode::CSRF_TOKEN_MISMATCH;
            $message = 'Missing or invalid CSRF token. Reload the page and try again.';
        } elseif ($exception instanceof AuthorizationException || $exception instanceof UnauthenticatedException) {
            // Plugin messages name the policy and the request target: keep the generic text.
        } elseif ($status < 500 && $exception instanceof HttpException && $exception->getMessage() !== '') {
            $message = $exception->getMessage();
        }

        $debugInfo = null;
        if ($debug) {
            $debugInfo = [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ];
        }

        return [
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'details' => $details,
            'debug' => $debugInfo,
        ];
    }

    /**
     * Status.
     *
     * @param \Throwable $exception Exception.
     * @return int
     */
    private static function status(Throwable $exception): int
    {
        if ($exception instanceof HttpErrorCodeInterface) {
            $code = (int)$exception->getCode();
            if ($code >= 400 && $code <= 599) {
                return $code;
            }
        }

        return 500;
    }
}
