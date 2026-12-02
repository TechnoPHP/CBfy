<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Core\RequestContext;
use App\Middleware\RequestIdMiddleware;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

class RequestIdMiddlewareTest extends TestCase
{
    public function testValidIncomingIdIsReused(): void
    {
        $this->assertSame('abc-123_def.456', RequestIdMiddleware::resolve('abc-123_def.456'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidIds(): array
    {
        return [
            'empty' => [''],
            'too short' => ['abc'],
            'too long' => [str_repeat('a', 65)],
            'html' => ['<script>alert(1)</script>'],
            'newline (log forging)' => ["abcdefgh\nINFO fake"],
            'spaces' => ['abc def ghi'],
        ];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIncomingIdIsReplaced(string $incoming): void
    {
        $id = RequestIdMiddleware::resolve($incoming);
        $this->assertNotSame($incoming, $id);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $id);
    }

    public function testIdIsExposedToHandlerAndResponseAndContextIsCleared(): void
    {
        $seen = [];
        $handler = new class ($seen) implements RequestHandlerInterface {
            /**
             * @param array<string, mixed> $seen
             */
            public function __construct(private array &$seen)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen['attribute'] = $request->getAttribute('requestId');
                $this->seen['context'] = RequestContext::requestId();

                return new Response();
            }
        };

        $request = (new ServerRequest())->withHeader('X-Request-Id', 'client-id-0001');
        $response = (new RequestIdMiddleware())->process($request, $handler);

        $this->assertSame('client-id-0001', $seen['attribute']);
        $this->assertSame('client-id-0001', $seen['context']);
        $this->assertSame('client-id-0001', $response->getHeaderLine('X-Request-Id'));
        $this->assertNull(RequestContext::requestId(), 'context must be cleared after the request');
    }

    public function testContextIsClearedWhenHandlerThrows(): void
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('boom');
            }
        };

        try {
            (new RequestIdMiddleware())->process(new ServerRequest(), $handler);
            $this->fail('Expected exception');
        } catch (RuntimeException) {
            $this->assertNull(RequestContext::requestId());
        }
    }
}
