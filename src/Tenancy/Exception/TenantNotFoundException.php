<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use App\Error\ErrorCode;

/**
 * Unknown host, inactive domain or terminated tenant. Deliberately generic: it does not
 * reveal whether a store ever existed at this address.
 */
class TenantNotFoundException extends TenantStateException
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        parent::__construct(ErrorCode::TENANT_NOT_FOUND, 'No store is served at this address.', 404);
    }

    /**
     * @inheritDoc
     */
    public function template(): string
    {
        return 'not_found';
    }
}
