<?php
declare(strict_types=1);

namespace App\Cms\Forms;

use App\Tenancy\TenantContextHolder;
use Cake\Core\Configure;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieInterface;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;

/**
 * Protects storefront forms (Phase 06, plan §10) without a session:
 *
 * - CSRF: a random cookie (HttpOnly, SameSite=Lax, so browsers don't send it with a POST from
 *   another site) and a hidden token = issue time + HMAC(cookie, time, store). A submission is
 *   accepted only when both match.
 * - Speed: a form submitted less than MIN_SECONDS after it was shown is treated as a bot
 *   (dropped silently); tokens expire after a day.
 * - Honeypot: the hidden "website" field must stay empty (dropped silently otherwise).
 */
final class FormGuard
{
    public const COOKIE = 'sf_form';

    public const FIELD = '_ft';

    public const HONEYPOT = 'website';

    public const MIN_SECONDS = 3;

    public const MAX_AGE = 86400;

    public const OK = 'ok';

    public const BOT = 'bot';

    public const INVALID = 'invalid';

    /**
     * The cookie value for this visitor (existing or new) and whether it must be set.
     *
     * @param \Cake\Http\ServerRequest $request Request.
     * @return array{0: string, 1: bool}
     */
    public static function cookieValue(ServerRequest $request): array
    {
        $value = $request->getCookie(self::COOKIE);
        if (is_string($value) && preg_match('/^[a-f0-9]{32}$/', $value)) {
            return [$value, false];
        }

        return [bin2hex(random_bytes(16)), true];
    }

    /**
     * @param string $cookie Cookie value.
     * @param int|null $now Time (tests).
     * @return string Hidden-field token.
     */
    public static function token(string $cookie, ?int $now = null): string
    {
        $issued = $now ?? DateTime::now()->getTimestamp();

        return $issued . '.' . self::sign($cookie, $issued);
    }

    /**
     * @param string $value Cookie value.
     * @param bool $secure HTTPS.
     * @return \Cake\Http\Cookie\CookieInterface
     */
    public static function cookie(string $value, bool $secure): CookieInterface
    {
        return Cookie::create(self::COOKIE, $value, [
            'path' => '/',
            'httponly' => true,
            'secure' => $secure,
            'samesite' => CookieInterface::SAMESITE_LAX,
        ]);
    }

    /**
     * @param \Cake\Http\ServerRequest $request Request.
     * @param int|null $now Time (tests).
     * @return string ok|bot|invalid
     */
    public static function check(ServerRequest $request, ?int $now = null): string
    {
        $now ??= DateTime::now()->getTimestamp();
        $honeypot = $request->getData(self::HONEYPOT);
        if (is_string($honeypot) && trim($honeypot) !== '') {
            return self::BOT;
        }
        $cookie = $request->getCookie(self::COOKIE);
        $token = $request->getData(self::FIELD);
        if (!is_string($cookie) || !preg_match('/^[a-f0-9]{32}$/', $cookie) || !is_string($token)) {
            return self::INVALID;
        }
        if (!preg_match('/^(\d{1,12})\.([A-Za-z0-9_-]{43})$/', $token, $m)) {
            return self::INVALID;
        }
        $issued = (int)$m[1];
        $expired = $issued > $now + 60 || $now - $issued > self::MAX_AGE;
        if (!hash_equals(self::sign($cookie, $issued), $m[2]) || $expired) {
            return self::INVALID;
        }

        return $now - $issued < self::MIN_SECONDS ? self::BOT : self::OK;
    }

    /**
     * @param string $cookie Cookie.
     * @param int $issued Issue time.
     * @return string
     */
    private static function sign(string $cookie, int $issued): string
    {
        $store = TenantContextHolder::current()->uuid ?? '-';
        $key = hash('sha256', 'storefront-forms|' . (string)Configure::read('Security.salt'), true);
        $mac = hash_hmac('sha256', $cookie . '|' . $issued . '|' . $store, $key, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
