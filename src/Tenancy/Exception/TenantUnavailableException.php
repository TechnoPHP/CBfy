<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use App\Error\ErrorCode;

/**
 * Store is provisioning / in error, its database is unreachable, or the registry is down
 * beyond the stale-if-error window. Retryable (503 + Retry-After).
 */
class TenantUnavailableException extends TenantStateException
{
    /**
     * @param string $message Client-safe message.
     * @param string|null $storeName Display name of a known tenant.
     * @param string $page Template: "unavailable" or "setting_up".
     */
    public function __construct(
        string $message = 'This store is temporarily unavailable. Please try again later.',
        ?string $storeName = null,
        private readonly string $page = 'unavailable',
    ) {
        parent::__construct(ErrorCode::TENANT_UNAVAILABLE, $message, 503, $storeName);
    }

    /**
     * @inheritDoc
     */
    public function template(): string
    {
        return $this->page;
    }
}
