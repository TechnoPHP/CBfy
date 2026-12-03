<?php
declare(strict_types=1);

namespace App\Test\TestSuite;

use Cake\Http\Response;
use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * PSR-15 handler that runs a closure (middleware tests).
 */
final class CallbackHandler implements RequestHandlerInterface
{
    /**
     * @param \Closure(\Psr\Http\Message\ServerRequestInterface): mixed $callback Callback.
     */
    public function __construct(private readonly Closure $callback)
    {
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $result = ($this->callback)($request);

        return $result instanceof ResponseInterface ? $result : new Response();
    }
}
