<?php
declare(strict_types=1);

namespace App\Error;

use Cake\Core\Exception\HttpErrorCodeInterface;
use RuntimeException;
use Throwable;

/**
 * Application exception that maps directly onto the API error envelope.
 *
 * Its message and details are sent to the client, so they must never contain
 * secrets, SQL, internal hostnames or another tenant's data.
 */
class ApiException extends RuntimeException implements HttpErrorCodeInterface
{
    /**
     * @param string $errorCode One of the ErrorCode constants.
     * @param string $message Client-safe message.
     * @param int $status HTTP status (4xx/5xx).
     * @param array<string, mixed> $details Client-safe structured details (e.g. field errors).
     * @param \Throwable|null $previous Previous exception (logged, never sent to the client).
     * @param array<string, string> $headers Extra response headers (e.g. Retry-After).
     */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        int $status,
        private readonly array $details = [],
        ?Throwable $previous = null,
        private readonly array $headers = [],
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * @param array<string, mixed> $fieldErrors Field => errors, as produced by Cake validation.
     * @return self
     */
    public static function validation(array $fieldErrors, string $message = 'The submitted data is invalid.'): self
    {
        return new self(ErrorCode::VALIDATION_FAILED, $message, 422, ['fields' => $fieldErrors]);
    }

    /**
     * 429 with Retry-After (Phase 03 rate limits).
     *
     * @param int $retryAfter Seconds until the client may retry.
     * @return self
     */
    public static function rateLimited(int $retryAfter): self
    {
        $retryAfter = max(1, $retryAfter);

        return new self(
            ErrorCode::RATE_LIMITED,
            'Too many attempts. Please wait and try again.',
            429,
            ['retry_after' => $retryAfter],
            null,
            ['Retry-After' => (string)$retryAfter],
        );
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Get error code.
     *
     * @return string
     */
    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
