<?php
declare(strict_types=1);

namespace App\Auth;

use App\Error\ApiException;
use Cake\Core\Configure;
use SensitiveParameter;

/**
 * Password rules (approved default, NIST-style): 12-200 characters and must not contain the
 * local part of the account's email address. No composition rules.
 */
final class PasswordPolicy
{
    /**
     * @param string $password Candidate password.
     * @param string $email Account email.
     * @return list<string> Client-safe error messages ([] = acceptable).
     */
    public static function errors(#[SensitiveParameter] string $password, string $email): array
    {
        $min = (int)Configure::read('Auth.password.minLength', 12);
        $max = (int)Configure::read('Auth.password.maxLength', 200);
        $length = mb_strlen($password);
        $errors = [];
        if ($length < $min) {
            $errors[] = "Use at least {$min} characters.";
        }
        if ($length > $max) {
            $errors[] = "Use at most {$max} characters.";
        }
        $local = mb_strtolower((string)strstr($email, '@', true));
        if (mb_strlen($local) >= 3 && str_contains(mb_strtolower($password), $local)) {
            $errors[] = 'The password must not contain your email name.';
        }

        return $errors;
    }

    /**
     * @param string $password Candidate password.
     * @param string $email Account email.
     * @param string $field Field name for the validation error.
     * @return void
     * @throws \App\Error\ApiException 422 when the password is not acceptable.
     */
    public static function assert(
        #[SensitiveParameter] string $password,
        string $email,
        string $field = 'password',
    ): void {
        $errors = self::errors($password, $email);
        if ($errors !== []) {
            throw ApiException::validation([$field => $errors]);
        }
    }
}
