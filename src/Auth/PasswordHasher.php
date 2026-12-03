<?php
declare(strict_types=1);

namespace App\Auth;

use SensitiveParameter;

/**
 * argon2id password hashing (PHP's password_* API with its current argon2id defaults).
 *
 * verifyOrDummy() always runs one full hash verification, also when the account does not exist
 * or has no password yet, so response time does not reveal whether an email is registered.
 */
final class PasswordHasher
{
    private static ?string $dummyHash = null;

    /**
     * @param string $password Plain password.
     * @return string Hash.
     */
    public static function hash(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    /**
     * @param string $password Plain password.
     * @param string|null $hash Stored hash (null = unknown account or no password set).
     * @return bool
     */
    public static function verifyOrDummy(#[SensitiveParameter] string $password, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            password_verify($password, self::dummyHash());

            return false;
        }

        return password_verify($password, $hash);
    }

    /**
     * @param string $hash Stored hash.
     * @return bool True when the hash was made with older parameters and should be replaced.
     */
    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID);
    }

    /**
     * @return string
     */
    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID);
    }
}
