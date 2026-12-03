<?php
declare(strict_types=1);

namespace App\Auth;

use Cake\Core\Configure;

/**
 * The two fully separate authentication systems of a store (decision P3-D6).
 *
 * Everything that could let one side affect the other is keyed by the realm: accounts table,
 * session cookie, session table, token table and token purposes, rate-limit buckets and the
 * audit actor type. A value from one realm is never looked up in the other.
 */
enum Realm: string
{
    case Staff = 'staff';
    case Customer = 'customer';

    /**
     * @return string Accounts table alias.
     */
    public function usersTable(): string
    {
        return $this === self::Staff ? 'StaffUsers' : 'Customers';
    }

    /**
     * @return string Sessions table alias.
     */
    public function sessionsTable(): string
    {
        return $this === self::Staff ? 'StaffSessions' : 'CustomerSessions';
    }

    /**
     * @return string Tokens table alias.
     */
    public function tokensTable(): string
    {
        return $this === self::Staff ? 'StaffAuthTokens' : 'CustomerAuthTokens';
    }

    /**
     * @return string Foreign key column to the account in the sessions/tokens tables.
     */
    public function userForeignKey(): string
    {
        return $this === self::Staff ? 'staff_user_id' : 'customer_id';
    }

    /**
     * @return list<string> Token purposes valid in this realm.
     */
    public function tokenPurposes(): array
    {
        return $this === self::Staff
            ? [TokenPurpose::INVITATION, TokenPurpose::PASSWORD_RESET]
            : [TokenPurpose::PASSWORD_RESET, TokenPurpose::EMAIL_VERIFICATION];
    }

    /**
     * @return string Session cookie name (STAFFSESSID / CUSTSESSID).
     */
    public function cookieName(): string
    {
        $default = $this === self::Staff ? 'STAFFSESSID' : 'CUSTSESSID';

        return (string)Configure::read("Auth.{$this->value}.cookie", $default);
    }

    /**
     * @return int Idle timeout in seconds.
     */
    public function idleTimeout(): int
    {
        return (int)Configure::read("Auth.{$this->value}.idleTimeout", $this === self::Staff ? 1800 : 86400);
    }

    /**
     * @return int Absolute session lifetime in seconds.
     */
    public function absoluteTimeout(): int
    {
        return (int)Configure::read("Auth.{$this->value}.absoluteTimeout", $this === self::Staff ? 43200 : 2592000);
    }
}
