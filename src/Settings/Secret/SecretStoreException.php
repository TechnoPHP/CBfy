<?php
declare(strict_types=1);

namespace App\Settings\Secret;

use RuntimeException;

/**
 * A secret could not be sealed or opened. The message never contains secret material.
 */
final class SecretStoreException extends RuntimeException
{
}
