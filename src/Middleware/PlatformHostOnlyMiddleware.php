<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Http\Exception\NotFoundException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Route middleware: the route exists only on platform hosts (TENANCY_PLATFORM_HOSTS).
 * On a store host it is a plain 404, so internal APIs are invisible on tenant domains.
 */
final class PlatformHostOnlyMiddleware implements MiddlewareInterface
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scope = $request->getAttribute(TenantResolutionMiddleware::ATTR_SCOPE);
        if ($scope !== TenantResolutionMiddleware::SCOPE_PLATFORM) {
            throw new NotFoundException();
        }

        return $handler->handle($request);
    }
}
