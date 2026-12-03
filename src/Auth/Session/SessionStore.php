<?php
declare(strict_types=1);

namespace App\Auth\Session;

use App\Auth\Realm;
use App\Tenancy\TenantContextHolder;
use Cake\Database\Expression\QueryExpression;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use SensitiveParameter;

/**
 * Server-side sessions stored in the TENANT database (decision P3-D1), one table per realm
 * (staff_sessions / customer_sessions, decision P3-D6).
 *
 * - The cookie holds 32 random bytes (base64url); the table stores only its SHA-256.
 * - Rows exist only for signed-in users; a new id is issued on every login (no fixation).
 * - A session is rejected when idle too long, past its absolute lifetime, or bound to a
 *   different tenant uuid (defence in depth on top of "the row lives in this store's DB").
 * - Expired rows are deleted when met and by an occasional bounded clean-up (plus
 *   `bin/cake tenant sessions-gc`).
 *
 * Cookies: HttpOnly, host-only (no Domain), SameSite=Lax, Secure outside development/test.
 * Staff cookies end with the browser session; customer cookies last until the absolute expiry.
 */
final class SessionStore
{
    private const FORMAT = '/^[A-Za-z0-9_-]{43}$/';
    /** Sliding expiry is written at most once per this many seconds per session. */
    private const TOUCH_INTERVAL = 60;

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Account id.
     * @param string|null $ip Client IP.
     * @param string|null $userAgent User agent.
     * @return string Raw session id for the cookie.
     */
    public function start(Realm $realm, int $userId, ?string $ip, ?string $userAgent): string
    {
        $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $now = DateTime::now();
        $ts = $now->getTimestamp();
        $table = self::table($realm);
        $table->saveOrFail($table->newEntity([
            'id' => hash('sha256', $raw),
            $realm->userForeignKey() => $userId,
            'tenant_uuid' => TenantContextHolder::require()->uuid,
            'expires' => $ts + $realm->idleTimeout(),
            'absolute_expires' => $ts + $realm->absoluteTimeout(),
            'ip' => $ip === null ? null : substr($ip, 0, 45),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            'created' => $now,
            'modified' => $now,
        ], ['accessibleFields' => ['*' => true]]));

        if (random_int(1, 50) === 1) {
            $this->gc($realm, 100);
        }

        return $raw;
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param string $raw Cookie value.
     * @return array{id: string, user_id: int, modified: int}|null Valid session or null.
     */
    public function find(Realm $realm, #[SensitiveParameter] string $raw): ?array
    {
        $tenant = TenantContextHolder::current();
        if ($tenant === null || !preg_match(self::FORMAT, $raw)) {
            return null;
        }
        $table = self::table($realm);
        $id = hash('sha256', $raw);
        $row = $table->find()->where(['id' => $id])->disableHydration()->first();
        if (!is_array($row)) {
            return null;
        }
        $now = DateTime::now()->getTimestamp();
        $expired = (int)$row['expires'] <= $now || (int)$row['absolute_expires'] <= $now;
        if ($row['tenant_uuid'] !== $tenant->uuid || $expired) {
            $table->deleteAll(['id' => $id]);

            return null;
        }
        $modified = $row['modified'] instanceof DateTime ? $row['modified']->getTimestamp() : 0;

        return ['id' => $id, 'user_id' => (int)$row[$realm->userForeignKey()], 'modified' => $modified];
    }

    /**
     * Extends the idle expiry (never past the absolute expiry). Throttled.
     *
     * @param \App\Auth\Realm $realm Realm.
     * @param array{id: string, user_id: int, modified: int} $session Session from find().
     * @return void
     */
    public function touch(Realm $realm, array $session): void
    {
        $now = DateTime::now();
        if ($now->getTimestamp() - $session['modified'] < self::TOUCH_INTERVAL) {
            return;
        }
        $table = self::table($realm);
        $table->updateAll(
            [
                'expires' => new QueryExpression(
                    'LEAST(absolute_expires, ' . ($now->getTimestamp() + $realm->idleTimeout()) . ')',
                ),
                'modified' => $now,
            ],
            ['id' => $session['id']],
        );
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param string $raw Cookie value.
     * @return void
     */
    public function destroy(Realm $realm, #[SensitiveParameter] string $raw): void
    {
        if (preg_match(self::FORMAT, $raw)) {
            self::table($realm)->deleteAll(['id' => hash('sha256', $raw)]);
        }
    }

    /**
     * Signs the account out everywhere (password change/reset, disable, role change).
     *
     * @param \App\Auth\Realm $realm Realm.
     * @param int $userId Account id.
     * @param string|null $keepId Hashed id of a session to keep (the caller's own), or null.
     * @return int Sessions removed.
     */
    public function destroyAllFor(Realm $realm, int $userId, ?string $keepId = null): int
    {
        $conditions = [$realm->userForeignKey() => $userId];
        if ($keepId !== null) {
            $conditions['id !='] = $keepId;
        }

        return self::table($realm)->deleteAll($conditions);
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param int|null $limit Max rows (null = all).
     * @return int Rows removed.
     */
    public function gc(Realm $realm, ?int $limit = null): int
    {
        $now = DateTime::now()->getTimestamp();
        $table = self::table($realm);
        $query = $table->deleteQuery()->where(['OR' => ['expires <=' => $now, 'absolute_expires <=' => $now]]);
        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->execute()->rowCount();
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param string $raw Session id.
     * @return \Cake\Http\Cookie\CookieInterface
     */
    public static function cookie(Realm $realm, #[SensitiveParameter] string $raw): CookieInterface
    {
        $expires = $realm === Realm::Customer
            ? DateTime::now()->addSeconds($realm->absoluteTimeout())
            : null;

        return Cookie::create($realm->cookieName(), $raw, self::cookieOptions() + ['expires' => $expires]);
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return \Cake\Http\Cookie\CookieInterface
     */
    public static function expiredCookie(Realm $realm): CookieInterface
    {
        return Cookie::create($realm->cookieName(), '', self::cookieOptions())->withExpired();
    }

    /**
     * @return array<string, mixed>
     */
    private static function cookieOptions(): array
    {
        return [
            'path' => '/',
            'httponly' => true,
            'secure' => !in_array((string)env('APP_ENV', 'production'), ['development', 'test'], true),
            'samesite' => CookieInterface::SAMESITE_LAX,
        ];
    }

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @return \Cake\ORM\Table
     */
    private static function table(Realm $realm): Table
    {
        $table = TableRegistry::getTableLocator()->get($realm->sessionsTable());

        return $table;
    }
}
