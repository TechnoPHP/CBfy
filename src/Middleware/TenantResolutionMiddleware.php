<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Tenancy\Exception\RegistryUnavailableException;
use App\Tenancy\Exception\TenantNotFoundException;
use App\Tenancy\Exception\TenantUnavailableException;
use App\Tenancy\HostNormalizer;
use App\Tenancy\Registry\TenantRegistryInterface;
use App\Tenancy\TenantConnectionManager;
use App\Tenancy\TenantContextHolder;
use App\Tenancy\TenantDbCredentials;
use App\Tenancy\TenantScope;
use App\Tenancy\TenantStatusPolicy;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Resolves the tenant from the Host header (and ONLY the Host header).
 *
 * Replaces Phase 01's HostHeaderMiddleware: the allow-list is now "platform hosts + active
 * registry domains", so Host header injection protection is kept.
 *
 * - Invalid host                          -> 400
 * - Platform host (TENANCY_PLATFORM_HOSTS) -> request continues WITHOUT a tenant
 * - Unknown host / inactive domain        -> 404 TENANT_NOT_FOUND (no tenant connection opened)
 * - Tenant not active                     -> TenantStatusPolicy (503 / 404)
 * - Registry down                         -> 503 TENANT_UNAVAILABLE (after stale-if-error)
 * - Active tenant                         -> TenantContext set, lazy tenant connection prepared,
 *                                            both ALWAYS cleared in `finally`.
 *
 * X-Forwarded-Host, X-Tenant-* headers, query strings and bodies are never consulted
 * (Cake trustProxy stays off).
 */
final class TenantResolutionMiddleware implements MiddlewareInterface
{
    public const ATTR_SCOPE = 'tenancyScope';
    public const ATTR_TENANT = 'tenant';
    public const SCOPE_PLATFORM = 'platform';
    public const SCOPE_TENANT = 'tenant';

    /**
     * @param \App\Tenancy\Registry\TenantRegistryInterface $registry Registry (cached).
     * @param \Closure(): \App\Tenancy\CredentialCipher $cipher Lazy cipher factory.
     * @param list<string> $platformHosts Normalised platform hosts.
     */
    public function __construct(
        private readonly TenantRegistryInterface $registry,
        private readonly Closure $cipher,
        private readonly array $platformHosts,
    ) {
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $host = HostNormalizer::normalize(self::rawHost($request));
        if ($host === null) {
            throw new ApiException(ErrorCode::BAD_REQUEST, 'Invalid Host header.', 400);
        }

        if (in_array($host, $this->platformHosts, true)) {
            return $handler->handle($request->withAttribute(self::ATTR_SCOPE, self::SCOPE_PLATFORM));
        }

        try {
            $record = $this->registry->findByHost($host);
        } catch (RegistryUnavailableException $e) {
            Log::error('Tenant registry unavailable; failing closed', [
                'cause' => $e->getPrevious() !== null ? $e->getPrevious()::class : null,
            ]);
            throw new TenantUnavailableException();
        }
        if ($record === null) {
            throw new TenantNotFoundException();
        }
        $rejection = TenantStatusPolicy::rejectionFor($record->status, $record->displayName);
        if ($rejection !== null) {
            throw $rejection;
        }

        $context = $record->toContext($host);
        $cipherFactory = $this->cipher;
        try {
            TenantContextHolder::set($context);
            TenantConnectionManager::activate(
                $context,
                static fn(): TenantDbCredentials => TenantScope::credentialLoader($record, $cipherFactory())(),
            );

            return $handler->handle(
                $request
                    ->withAttribute(self::ATTR_SCOPE, self::SCOPE_TENANT)
                    ->withAttribute(self::ATTR_TENANT, $context),
            );
        } finally {
            TenantConnectionManager::release();
            TenantContextHolder::clear();
        }
    }

    /**
     * The Host header as received. Never X-Forwarded-Host.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return string
     */
    private static function rawHost(ServerRequestInterface $request): string
    {
        if ($request instanceof ServerRequest) {
            $env = $request->getEnv('HTTP_HOST');
            if (is_string($env) && $env !== '') {
                return $env;
            }
        }
        $header = $request->getHeaderLine('Host');

        return $header !== '' ? $header : $request->getUri()->getHost();
    }

    /**
     * Platform hosts from config; empty config = the host of App.fullBaseUrl.
     *
     * @param array<mixed> $configured Configured hosts (untrusted config; non-strings are ignored).
     * @param mixed $fullBaseUrl App.fullBaseUrl.
     * @return list<string>
     */
    public static function platformHosts(array $configured, mixed $fullBaseUrl): array
    {
        if ($configured === [] && is_string($fullBaseUrl) && $fullBaseUrl !== '') {
            $configured = [(string)parse_url($fullBaseUrl, PHP_URL_HOST)];
        }
        $hosts = [];
        foreach ($configured as $host) {
            $normalised = is_string($host) ? HostNormalizer::normalize($host) : null;
            if ($normalised !== null) {
                $hosts[] = $normalised;
            }
        }

        return array_values(array_unique($hosts));
    }
}
