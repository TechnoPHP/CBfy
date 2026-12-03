<?php
declare(strict_types=1);

namespace App\Auth;

use App\Auth\Authenticator\TenantSessionAuthenticator;
use App\Auth\Session\SessionStore;
use App\Policy\RequestPolicy;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authorization\AuthorizationService;
use Authorization\AuthorizationServiceInterface;
use Authorization\AuthorizationServiceProviderInterface;
use Authorization\Policy\MapResolver;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Builds a FRESH authentication / authorization service for every request (the plugin
 * services hold per-request state), for one realm.
 *
 * Route scopes get their own provider: /api/v1/admin uses Realm::Staff only and
 * /api/v1/customer uses Realm::Customer only, so each route opens exactly one kind of session
 * (decision P3-D6).
 */
final class AuthServiceProvider implements AuthenticationServiceProviderInterface, AuthorizationServiceProviderInterface
{
    /**
     * @param \App\Auth\Realm $realm Realm.
     */
    public function __construct(private readonly Realm $realm)
    {
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        $service = new AuthenticationService();
        $service->authenticators()->set(
            'TenantSession',
            new TenantSessionAuthenticator($this->realm, new SessionStore(), new IdentityLoader()),
        );

        return $service;
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return \Authorization\AuthorizationServiceInterface
     */
    public function getAuthorizationService(ServerRequestInterface $request): AuthorizationServiceInterface
    {
        return new AuthorizationService(new MapResolver([ServerRequest::class => RequestPolicy::class]));
    }
}
