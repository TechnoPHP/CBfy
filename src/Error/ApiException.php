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
     */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        int $status,
        private readonly array $details = [],
        ?Throwable $previous = null,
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
