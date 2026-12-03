<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1;

use App\Service\Health\HealthCheckService;
use App\Test\TestCase\Service\Health\HealthCheckServiceTest;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * API tests for /api/v1/health/* and the shared API error envelope.
 */
class HealthControllerTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $this->assertContentType('application/json');

        return json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testLiveReturnsSuccessEnvelope(): void
    {
        $this->get('/api/v1/health/live');

        $this->assertResponseCode(200);
        $body = $this->json();
        $this->assertSame(['status' => 'ok'], $body['data']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $body['meta']['request_id']);
        $this->assertHeader('X-Request-Id', $body['meta']['request_id']);
        $this->assertHeader('Cache-Control', 'no-store');
    }

    public function testClientRequestIdIsEchoed(): void
    {
        $this->configRequest(['headers' => ['X-Request-Id' => 'lb-trace-000123']]);
        $this->get('/api/v1/health/live');

        $this->assertHeader('X-Request-Id', 'lb-trace-000123');
        $this->assertSame('lb-trace-000123', $this->json()['meta']['request_id']);
    }

    public function testReadyAgainstRealTestDatabase(): void
    {
        $this->get('/api/v1/health/ready');

        $this->assertResponseCode(200);
        $body = $this->json();
        $this->assertSame('ok', $body['data']['status']);
        $this->assertSame('database', $body['data']['checks'][0]['name']);
        $this->assertSame('ok', $body['data']['checks'][0]['status']);
    }

    public function testReadyReturns503ErrorEnvelopeWhenADependencyFails(): void
    {
        $this->mockService(HealthCheckService::class, function () {
            return new HealthCheckService([HealthCheckServiceTest::fakeCheck('database', false)]);
        });
        $this->get('/api/v1/health/ready');

        $this->assertResponseCode(503);
        $error = $this->json()['error'];
        $this->assertSame('SERVICE_UNAVAILABLE', $error['code']);
        $this->assertSame('fail', $error['details']['checks'][0]['status']);
        $this->assertNotEmpty($error['request_id']);
    }

    public function testReadinessResponseDoesNotRevealConnectionDetails(): void
    {
        $this->get('/api/v1/health/ready');
        $raw = (string)$this->_response->getBody();

        foreach (['host', 'password', 'username', (string)env('DB_TEST_DATABASE', 'ecommerce_core_test')] as $needle) {
            $this->assertStringNotContainsString($needle, $raw);
        }
    }

    public function testUnknownApiRouteIsJson404(): void
    {
        $this->get('/api/v1/does-not-exist');

        $this->assertResponseCode(404);
        $this->assertSame('NOT_FOUND', $this->json()['error']['code']);
    }

    public function testWrongMethodIs405WithAllowHeader(): void
    {
        $this->enableCsrfToken();
        $this->post('/api/v1/health/live');

        $this->assertResponseCode(405);
        $this->assertSame('METHOD_NOT_ALLOWED', $this->json()['error']['code']);
        $this->assertHeaderContains('Allow', 'GET');
    }

    public function testApiIsCsrfProtectedSincePhase03(): void
    {
        // Phase 03 (cookie sessions): a token-less unsafe request fails CSRF before the controller.
        $this->post('/api/v1/health/ready');
        $this->assertResponseCode(403);
        $this->assertSame('CSRF_TOKEN_MISMATCH', $this->json()['error']['code']);
    }

    public function testDebugBlockHiddenWhenDebugOff(): void
    {
        Configure::write('debug', false);
        $this->get('/api/v1/does-not-exist');

        $error = $this->json()['error'];
        $this->assertArrayNotHasKey('debug', $error);
        $this->assertStringNotContainsString('does-not-exist', (string)$this->_response->getBody());
    }

    public function testDebugBlockShownWhenDebugOn(): void
    {
        Configure::write('debug', true);
        $this->get('/api/v1/does-not-exist');

        $this->assertArrayHasKey('debug', $this->json()['error']);
    }
}
