<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\RequestContext;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Assigns every request a correlation id.
 *
 * An incoming X-Request-Id is reused only when it is a safe token (8-64 chars of
 * [A-Za-z0-9._-]) so a client cannot inject log-forging characters; otherwise a new
 * random id is generated. The id is stored as the `requestId` request attribute,
 * in RequestContext (for logs) and echoed in the X-Request-Id response header.
 *
 * Must be the OUTERMOST middleware so error responses also carry the id.
 */
class RequestIdMiddleware implements MiddlewareInterface
{
    public const HEADER = 'X-Request-Id';

    public const ATTRIBUTE = 'requestId';

    private const PATTERN = '/^[A-Za-z0-9._-]{8,64}$/';

    /**
     * Process.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler Handler.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $requestId = self::resolve($request->getHeaderLine(self::HEADER));
        RequestContext::setRequestId($requestId);

        try {
            $response = $handler->handle($request->withAttribute(self::ATTRIBUTE, $requestId));
        } finally {
            RequestContext::clear();
        }

        return $response->withHeader(self::HEADER, $requestId);
    }

    /**
     * @param string $incoming Raw incoming header value (may be empty).
     * @return string A safe request id.
     */
    public static function resolve(string $incoming): string
    {
        if (preg_match(self::PATTERN, $incoming) === 1) {
            return $incoming;
        }

        return bin2hex(random_bytes(16));
    }
}
