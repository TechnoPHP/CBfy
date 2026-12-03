<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Core\Exception\CakeException;
use Cake\Database\Connection;
use Cake\Database\Exception\DatabaseException;
use Cake\Datasource\ConnectionManager;
use Cake\Log\Log;
use Closure;
use PDOException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SensitiveParameter;

/**
 * HMAC-SHA256 request signatures for server-to-server internal APIs (docs/REGISTRY_CONTRACT.md).
 *
 * Headers:
 *   X-Signature-Key-Id     key id from REGISTRY_PUSH_KEYS ("keyid:secret[,keyid:secret]")
 *   X-Signature-Timestamp  unix seconds; must be within ±window of server time
 *   X-Signature-Nonce      16-64 chars [A-Za-z0-9_-], single use
 *   X-Signature            lowercase hex HMAC-SHA256(secret, canonical)
 *
 * canonical = METHOD "\n" PATH[?QUERY] "\n" TIMESTAMP "\n" NONCE "\n" hex(sha256(raw body))
 *             [ "\n" X-Platform-Actor ]   (only when that header is sent; Phase 03)
 *
 * Nonces are recorded in `idempotency_keys` (scope `registry.push`) AFTER the signature
 * verifies, so unsigned traffic cannot fill the table. Every failure gives the same 401;
 * the reason is logged (never the signature or secret).
 */
final class RequestSignatureMiddleware implements MiddlewareInterface
{
    public const NONCE_SCOPE = 'registry.push';
    /** Onboarding user id of the platform super admin (Phase 03 §8a); covered by the signature. */
    public const ACTOR_HEADER = 'X-Platform-Actor';
    public const MIN_SECRET_LENGTH = 32;
    private const NONCE_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

    /**
     * @var array<string, string> key id => secret
     */
    private array $keys;

    private Closure $clock;

    /**
     * @param string $keysConfig "keyid:secret[,keyid:secret]".
     * @param int $window Allowed clock skew in seconds.
     * @param string $connectionName Core connection for nonce storage.
     * @param \Closure|null $clock Returns the current unix time (tests).
     */
    public function __construct(
        #[SensitiveParameter]
        string $keysConfig,
        private readonly int $window = 300,
        private readonly string $connectionName = 'default',
        ?Closure $clock = null,
    ) {
        $this->keys = self::parseKeys($keysConfig);
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * @param string $keysConfig "keyid:secret[,keyid:secret]".
     * @return array<string, string> Valid keys only (secret >= 32 chars).
     */
    public static function parseKeys(#[SensitiveParameter] string $keysConfig): array
    {
        $keys = [];
        foreach (explode(',', $keysConfig) as $pair) {
            $parts = explode(':', trim($pair), 2);
            if (count($parts) !== 2) {
                continue;
            }
            [$id, $secret] = $parts;
            if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $id) && strlen($secret) >= self::MIN_SECRET_LENGTH) {
                $keys[$id] = $secret;
            }
        }

        return $keys;
    }

    /**
     * Canonical string to sign (shared with the Onboarding client and the tests).
     *
     * @param string $method HTTP method.
     * @param string $pathAndQuery Path with optional "?query".
     * @param string $timestamp Unix seconds.
     * @param string $nonce Nonce.
     * @param string $body Raw body.
     * @param string|null $platformActor X-Platform-Actor header value (Phase 03): when sent, it is
     *   appended as a sixth line, so it cannot be added, removed or changed without the key.
     * @return string
     */
    public static function canonical(
        string $method,
        string $pathAndQuery,
        string $timestamp,
        string $nonce,
        string $body,
        ?string $platformActor = null,
    ): string {
        $canonical = strtoupper($method) . "\n" . $pathAndQuery . "\n" . $timestamp . "\n" . $nonce . "\n"
            . hash('sha256', $body);

        return $platformActor === null || $platformActor === '' ? $canonical : $canonical . "\n" . $platformActor;
    }

    /**
     * @param string $secret Shared secret.
     * @param string $canonical Canonical string.
     * @return string Lowercase hex signature.
     */
    public static function sign(#[SensitiveParameter] string $secret, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $secret);
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $keyId = $request->getHeaderLine('X-Signature-Key-Id');
        $timestamp = $request->getHeaderLine('X-Signature-Timestamp');
        $nonce = $request->getHeaderLine('X-Signature-Nonce');
        $signature = strtolower($request->getHeaderLine('X-Signature'));

        if ($this->keys === []) {
            Log::error('Signed internal API called but REGISTRY_PUSH_KEYS has no valid key');
            $this->deny('no_keys_configured', $keyId);
        }
        if ($keyId === '' || !isset($this->keys[$keyId])) {
            $this->deny('unknown_key', $keyId);
        }
        if (!preg_match('/^\d{1,12}$/', $timestamp) || abs(($this->clock)() - (int)$timestamp) > $this->window) {
            $this->deny('timestamp_out_of_window', $keyId);
        }
        if (!preg_match(self::NONCE_PATTERN, $nonce)) {
            $this->deny('bad_nonce', $keyId);
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $signature)) {
            $this->deny('bad_signature_format', $keyId);
        }

        $body = (string)$request->getBody();
        $uri = $request->getUri();
        $pathAndQuery = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
        $expected = self::sign(
            $this->keys[$keyId],
            self::canonical(
                $request->getMethod(),
                $pathAndQuery,
                $timestamp,
                $nonce,
                $body,
                $request->getHeaderLine(self::ACTOR_HEADER),
            ),
        );
        if (!hash_equals($expected, $signature)) {
            $this->deny('signature_mismatch', $keyId);
        }

        $this->consumeNonce($keyId, $nonce, $body);

        return $handler->handle($request->withAttribute('signatureKeyId', $keyId));
    }

    /**
     * @param string $keyId Key id.
     * @param string $nonce Nonce.
     * @param string $body Body.
     * @return void
     */
    private function consumeNonce(string $keyId, string $nonce, string $body): void
    {
        $now = ($this->clock)();
        try {
            $db = ConnectionManager::get($this->connectionName);
            assert($db instanceof Connection);
            $db->execute(
                'INSERT INTO idempotency_keys'
                . ' (scope, idempotency_key, request_hash, status, expires_at, created, modified)'
                . ' VALUES (:scope, :ikey, :hash, :status, :expires, :now, :now2)',
                [
                    'scope' => self::NONCE_SCOPE,
                    'ikey' => $keyId . ':' . $nonce,
                    'hash' => hash('sha256', $body),
                    'status' => 'completed',
                    'expires' => gmdate('Y-m-d H:i:s', $now + 2 * $this->window),
                    'now' => gmdate('Y-m-d H:i:s', $now),
                    'now2' => gmdate('Y-m-d H:i:s', $now),
                ],
            );
            // Opportunistic cleanup of expired nonces (bounded).
            $db->execute(
                'DELETE FROM idempotency_keys WHERE scope = :scope AND expires_at < :now LIMIT 100',
                ['scope' => self::NONCE_SCOPE, 'now' => gmdate('Y-m-d H:i:s', $now)],
            );
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                $this->deny('nonce_replayed', $keyId);
            }
            Log::error('Nonce store unavailable', ['error_code' => $e->getCode()]);
            throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, 'The service is temporarily unavailable.', 503);
        } catch (DatabaseException | CakeException $e) {
            Log::error('Nonce store unavailable', ['cause' => $e::class]);
            throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, 'The service is temporarily unavailable.', 503);
        }
    }

    /**
     * @param string $reason Logged reason.
     * @param string $keyId Key id (logged; not secret).
     * @return never
     */
    private function deny(string $reason, string $keyId): never
    {
        Log::warning('Rejected signed request', ['reason' => $reason, 'key_id' => substr($keyId, 0, 64)]);

        throw new ApiException(ErrorCode::INVALID_SIGNATURE, 'Request signature is missing or invalid.', 401);
    }
}
