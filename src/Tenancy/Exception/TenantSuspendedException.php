<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use App\Error\ErrorCode;

/**
 * Store is suspended: storefront, admin and API are all blocked (P2-D4).
 */
class TenantSuspendedException extends TenantStateException
{
    /**
     * @param string|null $storeName Display name.
     */
    public function __construct(?string $storeName = null)
    {
        parent::__construct(ErrorCode::TENANT_SUSPENDED, 'This store is temporarily unavailable.', 503, $storeName);
    }

    /**
     * @inheritDoc
     */
    public function template(): string
    {
        return 'unavailable';
    }
}
