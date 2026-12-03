<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\Internal\V1;

use App\Middleware\RequestSignatureMiddleware;
use App\Test\TestCase\Tenancy\TenantRegistryWriterTest;
use App\Test\TestSuite\TestTenants;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PDO;

/**
 * PUT /api/internal/v1/tenants/{uuid}: HMAC-signed registry push from Onboarding.
 */
class TenantsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Tenants', 'app.TenantDomains', 'app.IdempotencyKeys'];

    private const UUID = 'push-tenant-1';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('tenant_registry');
    }

    private function secret(): string
    {
        $keys = RequestSignatureMiddleware::parseKeys((string)Configure::read('Tenancy.registryPushKeys'));

        return $keys['test-key'];
    }

    /**
     * @param array<string, mixed> $payload Body.
     * @param array<string, string> $override Header overrides.
     */
    private function push(
        array $payload,
        string $host = 'localhost',
        array $override = [],
        ?string $nonce = null,
        ?int $timestamp = null,
        string $uuid = self::UUID,
    ): void {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $path = '/api/internal/v1/tenants/' . $uuid;
        $ts = (string)($timestamp ?? time());
        $nonce ??= bin2hex(random_bytes(16));
        $signature = RequestSignatureMiddleware::sign(
            $this->secret(),
            RequestSignatureMiddleware::canonical('PUT', $path, $ts, $nonce, $body),
        );
        // configRequest() merges recursively; start clean so bodies don't accumulate across requests.
        $this->_request = [];
        $this->configRequest([
            'headers' => $override + [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Signature-Key-Id' => 'test-key',
                'X-Signature-Timestamp' => $ts,
                'X-Signature-Nonce' => $nonce,
                'X-Signature' => $signature,
            ],
            'input' => $body,
        ]);
        $this->put("http://{$host}{$path}");
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertSignatureRejected(): void
    {
        $this->assertResponseCode(401);
        $this->assertSame('INVALID_SIGNATURE', $this->json()['error']['code']);
        $this->assertSame(0, $this->tenantCount());
    }

    private function tenantCount(): int
    {
        $db = ConnectionManager::get('test');
        assert($db instanceof Connection);

        return (int)$db->execute('SELECT COUNT(*) FROM tenants')->fetchColumn(0);
    }

    public function testValidSignedPushIsApplied(): void
    {
        $this->push(TenantRegistryWriterTest::payload());
        $this->assertResponseCode(200);
        $this->assertSame(['result' => 'applied', 'registry_version' => 1], $this->json()['data']);
        $this->assertSame(1, $this->tenantCount());
        $this->assertResponseNotContains('password');
    }

    public function testStalePushIsAcknowledgedButIgnored(): void
    {
        $this->push(TenantRegistryWriterTest::payload(['registry_version' => 3]));
        $this->push(TenantRegistryWriterTest::payload(['registry_version' => 2, 'status' => 'suspended']));
        $this->assertResponseCode(200);
        $this->assertSame('ignored_stale', $this->json()['data']['result']);
    }

    public function testSuspensionTakesEffectOnTheNextRequest(): void
    {
        $this->push(TenantRegistryWriterTest::payload());
        $this->get('http://shop.example.com/api/v1/tenant');
        $this->assertResponseCode(200);

        $update = TenantRegistryWriterTest::payload(['registry_version' => 2, 'status' => 'suspended']);
        unset($update['database']);
        $this->push($update);
        $this->assertResponseCode(200);

        $this->get('http://shop.example.com/api/v1/tenant');
        $this->assertResponseCode(503);
        $this->assertSame('TENANT_SUSPENDED', $this->json()['error']['code']);
    }

    public function testTamperedBodyIsRejected(): void
    {
        $payload = TenantRegistryWriterTest::payload();
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $sig = RequestSignatureMiddleware::sign(
            $this->secret(),
            RequestSignatureMiddleware::canonical('PUT', '/api/internal/v1/tenants/' . self::UUID, $ts, $nonce, $body),
        );
        $payload['status'] = 'suspended';
        $this->push($payload, 'localhost', [
            'X-Signature' => $sig,
            'X-Signature-Timestamp' => $ts,
            'X-Signature-Nonce' => $nonce,
        ]);
        $this->assertSignatureRejected();
    }

    public function testSignatureForAnotherTenantPathIsRejected(): void
    {
        $body = json_encode(TenantRegistryWriterTest::payload(), JSON_THROW_ON_ERROR);
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $sig = RequestSignatureMiddleware::sign(
            $this->secret(),
            RequestSignatureMiddleware::canonical('PUT', '/api/internal/v1/tenants/other', $ts, $nonce, $body),
        );
        $this->push(TenantRegistryWriterTest::payload(), 'localhost', [
            'X-Signature' => $sig,
            'X-Signature-Timestamp' => $ts,
            'X-Signature-Nonce' => $nonce,
        ]);
        $this->assertSignatureRejected();
    }

    public function testMissingSignatureIsRejected(): void
    {
        $this->push(TenantRegistryWriterTest::payload(), 'localhost', ['X-Signature' => '']);
        $this->assertSignatureRejected();
    }

    public function testUnknownKeyIsRejected(): void
    {
        $this->push(TenantRegistryWriterTest::payload(), 'localhost', ['X-Signature-Key-Id' => 'other-key']);
        $this->assertSignatureRejected();
    }

    public function testExpiredOrFutureTimestampIsRejected(): void
    {
        $this->push(TenantRegistryWriterTest::payload(), timestamp: time() - 301);
        $this->assertSignatureRejected();
        $this->push(TenantRegistryWriterTest::payload(), timestamp: time() + 301);
        $this->assertSignatureRejected();
    }

    public function testReplayedNonceIsRejected(): void
    {
        $nonce = bin2hex(random_bytes(16));
        $ts = time();
        $this->push(TenantRegistryWriterTest::payload(), nonce: $nonce, timestamp: $ts);
        $this->assertResponseCode(200);

        $this->push(TenantRegistryWriterTest::payload(), nonce: $nonce, timestamp: $ts);
        $this->assertResponseCode(401);
        $this->assertSame('INVALID_SIGNATURE', $this->json()['error']['code']);
    }

    public function testNotReachableOnAStoreHost(): void
    {
        $this->push(TenantRegistryWriterTest::payload());
        $this->assertResponseCode(200);

        $this->push(TenantRegistryWriterTest::payload(['registry_version' => 2]), 'shop.example.com');
        $this->assertResponseCode(404);
    }

    public function testValidationErrorsUseTheEnvelope(): void
    {
        $this->push(['registry_version' => 1, 'status' => 'live']);
        $this->assertResponseCode(422);
        $body = $this->json();
        $this->assertSame('VALIDATION_FAILED', $body['error']['code']);
        $this->assertArrayHasKey('status', $body['error']['details']['fields']);
    }

    public function testHostConflictIs409(): void
    {
        $this->push(TenantRegistryWriterTest::payload());
        $this->push(TenantRegistryWriterTest::payload([], 'tnt_two', 'shop.example.com'), uuid: 'push-tenant-2');
        $this->assertResponseCode(409);
        $this->assertSame('CONFLICT', $this->json()['error']['code']);
    }

    private function signedPost(string $path, string $host = 'localhost'): void
    {
        $body = '{}';
        $ts = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $this->_request = [];
        $this->configRequest([
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Signature-Key-Id' => 'test-key',
                'X-Signature-Timestamp' => $ts,
                'X-Signature-Nonce' => $nonce,
                'X-Signature' => RequestSignatureMiddleware::sign(
                    $this->secret(),
                    RequestSignatureMiddleware::canonical('POST', $path, $ts, $nonce, $body),
                ),
            ],
            'input' => $body,
        ]);
        $this->post("http://{$host}{$path}");
    }

    public function testSetupRunsTenantMigrationsWithTheMigrationAccount(): void
    {
        TestTenants::requireDatabases();
        $alpha = TestTenants::register(TestTenants::ALPHA);
        $t = TestTenants::get(TestTenants::ALPHA);
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s', env('DB_HOST', '127.0.0.1'), (int)env('DB_PORT', '3306'), $t['db']),
            $t['migrator_user'],
            $t['migrator_password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        TestTenants::emptySchema(TestTenants::ALPHA);

        $this->signedPost('/api/internal/v1/tenants/' . $alpha['uuid'] . '/setup');
        $this->assertResponseCode(200);
        $this->assertSame(['result' => 'migrated', 'owner' => 'not_requested'], $this->json()['data']);
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cake_migrations'")->fetchColumn());

        // Idempotent.
        $this->signedPost('/api/internal/v1/tenants/' . $alpha['uuid'] . '/setup');
        $this->assertResponseCode(200);
    }

    public function testSetupForUnknownTenantIs404(): void
    {
        $this->signedPost('/api/internal/v1/tenants/not-registered/setup');
        $this->assertResponseCode(404);
    }

    public function testSetupRequiresSignatureAndPlatformHost(): void
    {
        $this->_request = [];
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post('/api/internal/v1/tenants/x/setup');
        $this->assertResponseCode(401);

        $this->push(TenantRegistryWriterTest::payload());
        $this->signedPost('/api/internal/v1/tenants/' . self::UUID . '/setup', 'shop.example.com');
        $this->assertResponseCode(404);
    }

    public function testUnsignedOtherMethodsAreRejectedBeforeRouting(): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get('/api/internal/v1/tenants/' . self::UUID);
        $this->assertResponseCode(401);
    }
}
