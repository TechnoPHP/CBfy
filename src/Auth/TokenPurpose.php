<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\Core\Configure;

/**
 * Purposes of single-use tokens. A token is only ever accepted for the purpose (and realm)
 * it was issued for.
 */
final class TokenPurpose
{
    public const INVITATION = 'invitation';
    public const PASSWORD_RESET = 'password_reset';
    public const EMAIL_VERIFICATION = 'email_verification';

    /**
     * @param string $purpose Purpose.
     * @return int Lifetime in seconds (approved defaults: 72 h / 60 min / 48 h).
     */
    public static function ttl(string $purpose): int
    {
        $defaults = [self::INVITATION => 259200, self::PASSWORD_RESET => 3600, self::EMAIL_VERIFICATION => 172800];

        return (int)Configure::read("Auth.tokenTtl.{$purpose}", $defaults[$purpose] ?? 3600);
    }
}
