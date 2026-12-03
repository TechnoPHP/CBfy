<?php
declare(strict_types=1);

namespace App\Tenancy\Exception;

use RuntimeException;

/**
 * Tenant credential encryption/decryption failed. The message never contains secrets.
 */
class CredentialCipherException extends RuntimeException
{
}
