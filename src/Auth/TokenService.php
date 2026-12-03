<?php
declare(strict_types=1);

namespace App\Auth;

use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Single-use tokens for invitations, password resets and email verification.
 *
 * - 32 random bytes, base64url (43 chars). Only the SHA-256 is stored; the raw token exists
 *   only in the emailed link (in the URL fragment).
 * - Issuing a new token invalidates the older unused tokens of the same user and purpose.
 * - consume() checks realm table, purpose, expiry and use, and marks the token used in the SAME
 *   transaction as the caller's work, so a failed action (e.g. a weak password) leaves the token
 *   usable and a used token can never be used twice.
 */
final class TokenService
{
    private const FORMAT = '/^[A-Za-z0-9_-]{43}$/';

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Account id.
     * @param string $purpose TokenPurpose constant valid for the realm.
     * @return string Raw token (put it in the link; never store or log it).
     */
    public function issue(Realm $realm, int $userId, string $purpose): string
    {
        self::assertPurpose($realm, $purpose);
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $table = self::table($realm);
        $fk = $realm->userForeignKey();
        $now = DateTime::now();

        $table->getConnection()->transactional(function () use ($table, $fk, $userId, $purpose, $raw, $now): void {
            $table->updateAll(
                ['used_at' => $now],
                [$fk => $userId, 'purpose' => $purpose, 'used_at IS' => null],
            );
            $table->saveOrFail($table->newEntity([
                $fk => $userId,
                'purpose' => $purpose,
                'token_hash' => hash('sha256', $raw),
                'expires_at' => $now->addSeconds(TokenPurpose::ttl($purpose)),
                'used_at' => null,
                'created' => $now,
            ], ['accessibleFields' => ['*' => true]]));
        });

        return $raw;
    }

    /**
     * Validates and uses a token, running $work in the same transaction.
     *
     * @template T
     * @param \App\Auth\Realm $realm Realm.
     * @param string $raw Raw token from the client.
     * @param string $purpose Expected purpose.
     * @param callable(int): T $work Receives the account id; throwing rolls back (token stays unused).
     * @return T
     * @throws \App\Error\ApiException 400 INVALID_TOKEN.
     */
    public function consume(Realm $realm, #[SensitiveParameter] string $raw, string $purpose, callable $work): mixed
    {
        self::assertPurpose($realm, $purpose);
        if (!preg_match(self::FORMAT, $raw)) {
            throw self::invalid();
        }
        $table = self::table($realm);
        $fk = $realm->userForeignKey();

        return $table->getConnection()->transactional(function () use ($table, $fk, $raw, $purpose, $work): mixed {
            $row = $table->find()
                ->where(['token_hash' => hash('sha256', $raw)])
                ->epilog('FOR UPDATE')
                ->disableHydration()
                ->first();
            $now = DateTime::now();
            if (
                !is_array($row)
                || $row['purpose'] !== $purpose
                || $row['used_at'] !== null
                || $row['expires_at'] === null
                || DateTime::parse($row['expires_at'])->lessThanOrEquals($now)
            ) {
                throw self::invalid();
            }
            $table->updateAll(['used_at' => $now], ['id' => $row['id'], 'used_at IS' => null]);

            return $work((int)$row[$fk]);
        });
    }

    /**
     * Invalidates all unused tokens of a user for a purpose (e.g. after a password change).
     *
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Account id.
     * @param string $purpose Purpose.
     * @return void
     */
    public function invalidate(Realm $realm, int $userId, string $purpose): void
    {
        self::table($realm)->updateAll(
            ['used_at' => DateTime::now()],
            [$realm->userForeignKey() => $userId, 'purpose' => $purpose, 'used_at IS' => null],
        );
    }

    /**
     * The one error for every unusable link (unknown, expired, used, wrong purpose or realm).
     *
     * @return \App\Error\ApiException
     */
    public static function invalidToken(): ApiException
    {
        return self::invalid();
    }

    /**
     * @return \App\Error\ApiException
     */
    private static function invalid(): ApiException
    {
        return new ApiException(
            ErrorCode::INVALID_TOKEN,
            'This link is invalid or has expired. Request a new one.',
            400,
        );
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param string $purpose Purpose.
     * @return void
     */
    private static function assertPurpose(Realm $realm, string $purpose): void
    {
        if (!in_array($purpose, $realm->tokenPurposes(), true)) {
            throw new InvalidArgumentException("Token purpose {$purpose} is not valid for realm {$realm->value}.");
        }
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return \Cake\ORM\Table
     */
    private static function table(Realm $realm): Table
    {
        $table = TableRegistry::getTableLocator()->get($realm->tokensTable());

        return $table;
    }
}
