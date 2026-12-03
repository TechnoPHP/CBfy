<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use App\Error\ApiException;

/**
 * Base for "this store cannot be served" outcomes. AppExceptionRenderer renders these as
 * the tenant state pages (HTML, noindex) or the API error envelope, adding Retry-After
 * on 503.
 */
abstract class TenantStateException extends ApiException
{
    /**
     * @param string $errorCode ErrorCode constant.
     * @param string $message Client-safe message.
     * @param int $status HTTP status.
     * @param string|null $storeName Display name of a KNOWN tenant (503 pages only).
     */
    public function __construct(
        string $errorCode,
        string $message,
        int $status,
        private readonly ?string $storeName = null,
    ) {
        parent::__construct($errorCode, $message, $status);
    }

    /**
     * Template in templates/TenantState/.
     *
     * @return string
     */
    abstract public function template(): string;

    /**
     * @return string|null
     */
    public function storeName(): ?string
    {
        return $this->storeName;
    }
}
