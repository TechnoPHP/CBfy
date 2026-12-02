<?php
declare(strict_types=1);

namespace App\Test\TestCase\Error;

use App\Error\ApiErrorMapper;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Routing\Exception\MissingRouteException;
use Cake\TestSuite\TestCase;
use PDOException;
use RuntimeException;

class ApiErrorMapperTest extends TestCase
{
    public function testApiExceptionKeepsCodeMessageAndDetails(): void
    {
        $e = ApiException::validation(['email' => ['format' => 'Invalid email']]);
        $error = ApiErrorMapper::map($e, false);

        $this->assertSame(422, $error['status']);
        $this->assertSame(ErrorCode::VALIDATION_FAILED, $error['code']);
        $this->assertSame(['fields' => ['email' => ['format' => 'Invalid email']]], $error['details']);
        $this->assertNull($error['debug']);
    }

    public function testHttpExceptionMessageIsUsedFor4xx(): void
    {
        $error = ApiErrorMapper::map(new ForbiddenException('Store is suspended.'), false);

        $this->assertSame(403, $error['status']);
        $this->assertSame(ErrorCode::FORBIDDEN, $error['code']);
        $this->assertSame('Store is suspended.', $error['message']);
    }

    public function testInternalRoutingMessageIsNotExposed(): void
    {
        $error = ApiErrorMapper::map(new MissingRouteException(['url' => '/api/v1/secret-path']), false);

        $this->assertSame(404, $error['status']);
        $this->assertSame(ErrorCode::NOT_FOUND, $error['code']);
        $this->assertStringNotContainsString('secret-path', $error['message']);
    }

    public function testUnexpectedExceptionIsGeneric500WithoutDebug(): void
    {
        $e = new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'ecom_app'@'localhost'");
        $error = ApiErrorMapper::map($e, false);

        $this->assertSame(500, $error['status']);
        $this->assertSame(ErrorCode::INTERNAL_ERROR, $error['code']);
        $this->assertSame('An internal error occurred.', $error['message']);
        $this->assertStringNotContainsString('ecom_app', json_encode($error, JSON_THROW_ON_ERROR));
    }

    public function testDebugInfoOnlyWhenDebugEnabled(): void
    {
        $error = ApiErrorMapper::map(new RuntimeException('internal detail'), true);

        $this->assertIsArray($error['debug']);
        $this->assertSame(RuntimeException::class, $error['debug']['exception']);
        $this->assertSame('internal detail', $error['debug']['message']);
        $this->assertSame('An internal error occurred.', $error['message'], 'top-level message stays generic');
    }

    public function testNotFoundExceptionDefaultMessage(): void
    {
        $error = ApiErrorMapper::map(new NotFoundException(), false);
        $this->assertSame(404, $error['status']);
        $this->assertNotSame('', $error['message']);
    }
}
