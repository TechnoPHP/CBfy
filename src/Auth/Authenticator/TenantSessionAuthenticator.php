<?php
declare(strict_types=1);

namespace App\Auth\Authenticator;

use App\Auth\IdentityLoader;
use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use ArrayAccess;
use Authentication\Authenticator\AuthenticatorInterface;
use Authentication\Authenticator\PersistenceInterface;
use Authentication\Authenticator\Result;
use Authentication\Authenticator\ResultInterface;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * cakephp/authentication authenticator for ONE realm (staff or customer): reads that realm's
 * cookie only (STAFFSESSID or CUSTSESSID) and looks the session up in that realm's table only,
 * so a customer cookie is meaningless on admin routes and the reverse (decision P3-D6).
 *
 * Signing in is done by the login endpoints through SessionStore::start() (new id every time);
 * this class validates sessions, slides the idle expiry (persistIdentity) and signs out
 * (clearIdentity).
 */
final class TenantSessionAuthenticator implements AuthenticatorInterface, PersistenceInterface
{
    public const SESSION_ATTRIBUTE = 'authSession';

    /**
     * @param \App\Auth\Realm $realm Realm.
     * @param \App\Auth\Session\SessionStore $sessions Store.
     * @param \App\Auth\IdentityLoader $identities Loader.
     */
    public function __construct(
        private readonly Realm $realm,
        private readonly SessionStore $sessions,
        private readonly IdentityLoader $identities,
    ) {
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return \Authentication\Authenticator\ResultInterface
     */
    public function authenticate(ServerRequestInterface $request): ResultInterface
    {
        $raw = self::cookieValue($request, $this->realm);
        if ($raw === null) {
            return new Result(null, Result::FAILURE_CREDENTIALS_MISSING);
        }
        $session = $this->sessions->find($this->realm, $raw);
        if ($session === null) {
            return new Result(null, Result::FAILURE_CREDENTIALS_INVALID);
        }
        $identity = $this->identities->load($this->realm, $session['user_id']);
        if ($identity === null) {
            // Disabled (or otherwise inactive) since the session started.
            $this->sessions->destroyAllFor($this->realm, $session['user_id']);

            return new Result(null, Result::FAILURE_IDENTITY_NOT_FOUND);
        }
        $identity['session'] = $session;

        return new Result($identity, Result::SUCCESS);
    }

    /**
     * Called by AuthenticationMiddleware after every authenticated request: slides the idle expiry.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Message\ResponseInterface $response Response.
     * @param \ArrayAccess<string, mixed>|array<string, mixed> $identity Identity data.
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function persistIdentity(
        ServerRequestInterface $request,
        ResponseInterface $response,
        ArrayAccess|array $identity,
    ): array {
        $session = $identity['session'] ?? null;
        if (is_array($session) && isset($session['id'], $session['user_id'], $session['modified'])) {
            /** @var array{id: string, user_id: int, modified: int} $session */
            $this->sessions->touch($this->realm, $session);
        }

        return ['request' => $request, 'response' => $response];
    }

    /**
     * Sign out: deletes the session row and expires the cookie.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Message\ResponseInterface $response Response.
     * @return array{request: \Psr\Http\Message\ServerRequestInterface, response: \Psr\Http\Message\ResponseInterface}
     */
    public function clearIdentity(ServerRequestInterface $request, ResponseInterface $response): array
    {
        $raw = self::cookieValue($request, $this->realm);
        if ($raw !== null) {
            $this->sessions->destroy($this->realm, $raw);
        }
        if ($response instanceof Response) {
            $response = $response->withCookie(SessionStore::expiredCookie($this->realm));
        }

        return ['request' => $request, 'response' => $response];
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \App\Auth\Realm $realm Realm.
     * @return string|null
     */
    public static function cookieValue(ServerRequestInterface $request, Realm $realm): ?string
    {
        $value = $request instanceof ServerRequest
            ? $request->getCookie($realm->cookieName())
            : ($request->getCookieParams()[$realm->cookieName()] ?? null);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
