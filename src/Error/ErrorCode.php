<?php
declare(strict_types=1);

namespace App\Error;

/**
 * Stable, machine-readable API error codes (documented in docs/API_STANDARDS.md).
 *
 * Clients branch on these codes, never on message text. Add new codes here and in
 * the docs; never rename or reuse an existing code.
 */
final class ErrorCode
{
    public const BAD_REQUEST = 'BAD_REQUEST';
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';
    public const FORBIDDEN = 'FORBIDDEN';
    public const NOT_FOUND = 'NOT_FOUND';
    public const METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    public const CONFLICT = 'CONFLICT';
    public const VALIDATION_FAILED = 'VALIDATION_FAILED';
    public const RATE_LIMITED = 'RATE_LIMITED';
    public const REQUEST_ERROR = 'REQUEST_ERROR';
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';
    public const SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';

    // Phase 02: tenancy and signed internal APIs.
    /** 404: no active store at this host (unknown, inactive domain, or terminated). */
    public const TENANT_NOT_FOUND = 'TENANT_NOT_FOUND';
    /** 503: store is being provisioned, is in an error state, or its database is unreachable. */
    public const TENANT_UNAVAILABLE = 'TENANT_UNAVAILABLE';
    /** 503: store is suspended. */
    public const TENANT_SUSPENDED = 'TENANT_SUSPENDED';
    /** 401: missing, invalid, expired or replayed request signature (internal APIs). */
    public const INVALID_SIGNATURE = 'INVALID_SIGNATURE';

    // Phase 03: authentication and authorization (docs/AUTH_ARCHITECTURE.md).
    /** 401: login failed (unknown email, wrong password, disabled or locked account: one message). */
    public const INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    /** 403: customer login before the email address was verified. */
    public const EMAIL_NOT_VERIFIED = 'EMAIL_NOT_VERIFIED';
    /** 400: invitation / reset / verification token is unknown, expired, used or for another purpose. */
    public const INVALID_TOKEN = 'INVALID_TOKEN';
    /** 403: unsafe request without a valid X-CSRF-Token header matching the csrfToken cookie. */
    public const CSRF_TOKEN_MISMATCH = 'CSRF_TOKEN_MISMATCH';

    // Phase 05 Addendum A.
    /** 409: an upload needs the store's own media storage (Settings -> Integrations -> Media storage). */
    public const MEDIA_STORAGE_NOT_CONFIGURED = 'MEDIA_STORAGE_NOT_CONFIGURED';

    /**
     * Default code and client-safe message for an HTTP status.
     *
     * @param int $status HTTP status code.
     * @return array{0: string, 1: string}
     */
    public static function forStatus(int $status): array
    {
        return match ($status) {
            400 => [self::BAD_REQUEST, 'The request is invalid.'],
            401 => [self::UNAUTHENTICATED, 'Authentication is required.'],
            403 => [self::FORBIDDEN, 'You do not have permission to perform this action.'],
            404 => [self::NOT_FOUND, 'The requested resource was not found.'],
            405 => [self::METHOD_NOT_ALLOWED, 'This HTTP method is not allowed for this resource.'],
            409 => [self::CONFLICT, 'The request conflicts with the current state of the resource.'],
            422 => [self::VALIDATION_FAILED, 'The submitted data is invalid.'],
            429 => [self::RATE_LIMITED, 'Too many requests. Please retry later.'],
            503 => [self::SERVICE_UNAVAILABLE, 'The service is temporarily unavailable.'],
            default => $status >= 400 && $status < 500
                ? [self::REQUEST_ERROR, 'The request could not be processed.']
                : [self::INTERNAL_ERROR, 'An internal error occurred.'],
        };
    }
}
