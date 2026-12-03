<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Auth\Permission;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Route middleware (after authentication): every route declares `_permission` in its route
 * defaults. Unless it is Permission::PUBLIC, a signed-in identity is required: otherwise
 * 401 UNAUTHENTICATED. (Authorization of the specific permission follows in RequestPolicy;
 * a route without `_permission` is denied there.)
 */
final class RequireIdentityMiddleware implements MiddlewareInterface
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $permission = $request instanceof ServerRequest ? $request->getParam('_permission') : null;
        if ($permission !== Permission::PUBLIC && $request->getAttribute('identity') === null) {
            throw new ApiException(ErrorCode::UNAUTHENTICATED, 'Authentication is required.', 401);
        }

        return $handler->handle($request);
    }
}
