<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use RuntimeException;

/**
 * The tenant registry (core DB) could not be read. Resolution fails closed (503)
 * unless a recent cached record may be served (stale-if-error).
 */
class RegistryUnavailableException extends RuntimeException
{
}
