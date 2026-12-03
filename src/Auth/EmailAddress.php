<?php
declare(strict_types=1);

namespace App\Auth;

/**
 * Account email handling: stored and compared in lowercase, trimmed.
 */
final class EmailAddress
{
    /**
     * @param mixed $email Input.
     * @return string Normalised email ('' when not a string).
     */
    public static function normalize(mixed $email): string
    {
        return is_string($email) ? mb_strtolower(trim($email)) : '';
    }

    /**
     * @param string $email Normalised email.
     * @return bool
     */
    public static function isValid(string $email): bool
    {
        return $email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
