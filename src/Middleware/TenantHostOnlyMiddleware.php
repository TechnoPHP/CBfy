<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Http\Exception\NotFoundException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Route middleware: the route exists only on store hosts. On the platform host it is a plain
 * 404, so there is no login of any kind on the platform host (Phase 03 §15).
 */
final class TenantHostOnlyMiddleware implements MiddlewareInterface
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scope = $request->getAttribute(TenantResolutionMiddleware::ATTR_SCOPE);
        if ($scope !== TenantResolutionMiddleware::SCOPE_TENANT) {
            throw new NotFoundException();
        }

        return $handler->handle($request);
    }
}
