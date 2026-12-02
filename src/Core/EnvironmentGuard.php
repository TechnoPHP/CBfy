<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use SensitiveParameter;

/**
 * Fails fast when a non-development environment is configured unsafely.
 *
 * Called from config/bootstrap.php. Unknown APP_ENV values are treated as
 * production so that a typo can never relax the checks.
 */
final class EnvironmentGuard
{
    public const RELAXED_ENVIRONMENTS = ['development', 'test'];

    public const MIN_SALT_LENGTH = 32;

    private const PLACEHOLDER_SALTS = ['__SALT__', ''];

    /**
     * @param string $appEnv APP_ENV value.
     * @param bool $debug Effective debug flag.
     * @param string $salt Effective Security.salt.
     * @param string|null $fullBaseUrl APP_FULL_BASE_URL value.
     * @return void
     * @throws \RuntimeException When the configuration is unsafe.
     */
    public static function assertSafe(
        string $appEnv,
        bool $debug,
        #[SensitiveParameter]
        string $salt,
        ?string $fullBaseUrl,
    ): void {
        $problems = self::problems($appEnv, $debug, $salt, $fullBaseUrl);
        if ($problems !== []) {
            throw new RuntimeException('Unsafe configuration: ' . implode('; ', $problems));
        }
    }

    /**
     * @param string $appEnv APP_ENV value.
     * @param bool $debug Effective debug flag.
     * @param string $salt Effective Security.salt.
     * @param string|null $fullBaseUrl APP_FULL_BASE_URL value.
     * @return list<string> Human-readable problems; empty when safe. Never contains secret values.
     */
    public static function problems(
        string $appEnv,
        bool $debug,
        #[SensitiveParameter]
        string $salt,
        ?string $fullBaseUrl,
    ): array {
        $problems = [];
        if (in_array($salt, self::PLACEHOLDER_SALTS, true) || strlen($salt) < self::MIN_SALT_LENGTH) {
            $problems[] = sprintf('SECURITY_SALT must be set to at least %d characters', self::MIN_SALT_LENGTH);
        }

        if (in_array($appEnv, self::RELAXED_ENVIRONMENTS, true)) {
            return $problems;
        }

        if ($debug) {
            $problems[] = 'DEBUG must be false outside development/test';
        }
        if ($fullBaseUrl === null || !str_starts_with($fullBaseUrl, 'https://')) {
            $problems[] = 'APP_FULL_BASE_URL must be set to an https:// URL outside development/test';
        }

        return $problems;
    }
}
