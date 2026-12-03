<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Error\ApiException;
use App\Log\Formatter\RedactingJsonFormatter;
use App\Middleware\TenantResolutionMiddleware;
use App\Tenancy\Exception\TenantNotFoundException;
use App\Tenancy\Exception\TenantRequiredException;
use App\Tenancy\Exception\TenantSuspendedException;
use App\Tenancy\Exception\TenantUnavailableException;
use App\Tenancy\Registry\TenantRegistryInterface;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantConnectionManager;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantContextHolder;
use App\Tenancy\TenantScope;
use App\Test\TestSuite\CallbackHandler;
use App\Test\TestSuite\FakeTenantRegistry;
use App\Test\TestSuite\TestTenants;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\TestCase;
use LogicException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Acceptance criteria with REAL tenant databases (tnt_testalpha, tnt_testbeta):
 * two tenants -> two databases; unknown hosts rejected; no cross-tenant leakage;
 * spoofed headers ignored; grants isolate tenants; no secrets in logs.
 */
class TenantIsolationTest extends TestCase
{
    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    /**
     * @var array{uuid: string, host: string, db: string}
     */
    private array $alpha;

    /**
     * @var array{uuid: string, host: string, db: string}
     */
    private array $beta;

    protected function setUp(): void
    {
        parent::setUp();
        TestTenants::requireDatabases();
        Cache::clear('tenant_registry');
        $this->alpha = TestTenants::register(TestTenants::ALPHA);
        $this->beta = TestTenants::register(TestTenants::BETA);
    }

    protected function tearDown(): void
    {
        TenantConnectionManager::release();
        TenantContextHolder::clear();
        Log::drop('capture');
        parent::tearDown();
    }

    private function middleware(?TenantRegistryInterface $registry = null): TenantResolutionMiddleware
    {
        return new TenantResolutionMiddleware(
            $registry ?? TenancyFactory::registry(),
            static fn() => TenancyFactory::cipher(),
            ['localhost'],
        );
    }

    /**
     * @param array<string, string> $env Extra environment (headers as HTTP_*).
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Body.
     */
    private function request(string $host, array $env = [], array $query = [], array $post = []): ServerRequest
    {
        return new ServerRequest([
            'url' => '/api/v1/tenant',
            'environment' => ['HTTP_HOST' => $host, 'REQUEST_METHOD' => 'GET'] + $env,
            'query' => $query,
            'post' => $post,
        ]);
    }

    /**
     * Runs a request and returns what the handler saw: tenant uuid and the database/user the
     * tenant connection is actually connected as.
     *
     * @return array{uuid: string|null, db: string|null, user: string|null}
     */
    private function resolve(ServerRequest $request): array
    {
        $seen = ['uuid' => null, 'db' => null, 'user' => null];
        $this->middleware()->process($request, new CallbackHandler(function () use (&$seen): void {
            $seen['uuid'] = TenantContextHolder::current()?->uuid;
            $row = TenantConnectionManager::connection()
                ->execute('SELECT DATABASE() AS db, CURRENT_USER() AS u')->fetch('assoc');
            $seen['db'] = $row['db'] ?? null;
            $seen['user'] = $row['u'] ?? null;
        }));

        return $seen;
    }

    private function assertNothingActive(): void
    {
        $this->assertNull(TenantContextHolder::current(), 'tenant context leaked');
        $this->assertFalse(TenantConnectionManager::isActive(), 'tenant connection state leaked');
        $this->assertNotContains(TenantConnectionManager::CONNECTION, ConnectionManager::configured(), 'tenant connection config leaked');
    }

    public function testTwoTenantsResolveToDifferentDatabases(): void
    {
        $a = $this->resolve($this->request($this->alpha['host']));
        $b = $this->resolve($this->request($this->beta['host']));

        $this->assertSame([$this->alpha['uuid'], 'tnt_testalpha'], [$a['uuid'], $a['db']]);
        $this->assertSame([$this->beta['uuid'], 'tnt_testbeta'], [$b['uuid'], $b['db']]);
        $this->assertStringStartsWith('tnt_testalpha_app@', (string)$a['user'], 'runtime (DML) account must be used');
        $this->assertStringStartsWith('tnt_testbeta_app@', (string)$b['user']);
    }

    public function testAlphaBetaAlphaInOneProcessDoesNotLeak(): void
    {
        foreach ([$this->alpha, $this->beta, $this->alpha, $this->beta] as $tenant) {
            $seen = $this->resolve($this->request($tenant['host']));
            $this->assertSame($tenant['db'], $seen['db']);
            $this->assertSame($tenant['uuid'], $seen['uuid']);
            $this->assertNothingActive();
        }
    }

    public function testExceptionMidRequestStillClearsTenantState(): void
    {
        try {
            $this->middleware()->process(
                $this->request($this->alpha['host']),
                new CallbackHandler(function (): void {
                    TenantConnectionManager::connection();
                    throw new RuntimeException('boom');
                }),
            );
            $this->fail('exception expected');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertNothingActive();

        $this->assertSame('tnt_testbeta', $this->resolve($this->request($this->beta['host']))['db']);
    }

    public function testUnknownHostIsRejectedWithoutOpeningATenantConnection(): void
    {
        $called = false;
        try {
            $this->middleware()->process(
                $this->request('unknown.test.local'),
                new CallbackHandler(function () use (&$called): void {
                    $called = true;
                }),
            );
            $this->fail('expected TenantNotFoundException');
        } catch (TenantNotFoundException) {
            $this->assertFalse($called);
        }
        $this->assertNothingActive();
    }

    public function testSpoofedTenantHeadersQueryAndBodyAreIgnored(): void
    {
        $seen = $this->resolve($this->request(
            $this->alpha['host'],
            [
                'HTTP_X_FORWARDED_HOST' => $this->beta['host'],
                'HTTP_X_TENANT_ID' => $this->beta['uuid'],
                'HTTP_X_TENANT_DB' => 'tnt_testbeta',
            ],
            ['tenant' => $this->beta['uuid'], 'db_name' => 'tnt_testbeta'],
            ['tenant_uuid' => $this->beta['uuid'], 'db_name' => 'tnt_testbeta'],
        ));
        $this->assertSame('tnt_testalpha', $seen['db']);
        $this->assertSame($this->alpha['uuid'], $seen['uuid']);
    }

    public function testInvalidHostHeaderIsRejected(): void
    {
        try {
            $this->middleware()->process($this->request('evil.com/../x'), new CallbackHandler(fn() => null));
            $this->fail('expected 400');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->getCode());
        }
    }

    public function testPlatformHostHasNoTenant(): void
    {
        $this->middleware()->process($this->request('localhost'), new CallbackHandler(function (): void {
            $this->assertNull(TenantContextHolder::current());
            $this->expectException(TenantRequiredException::class);
            TenantConnectionManager::connection();
        }));
    }

    public function testRegistryOutageWithoutCacheFailsClosed(): void
    {
        $down = new FakeTenantRegistry();
        $down->down = true;
        $this->expectException(TenantUnavailableException::class);
        (new TenantResolutionMiddleware($down, static fn() => TenancyFactory::cipher(), ['localhost']))
            ->process($this->request($this->alpha['host']), new CallbackHandler(fn() => null));
    }

    public function testRuntimeAccountCannotReachAnotherTenantOrChangeSchema(): void
    {
        $alpha = TestTenants::get(TestTenants::ALPHA);
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s', env('DB_HOST', '127.0.0.1'), (int)env('DB_PORT', '3306'), 'tnt_testalpha'),
            $alpha['app_user'],
            $alpha['app_password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        foreach (
            [
                'SELECT COUNT(*) FROM tnt_testbeta.cake_migrations' => [1044, 1142],
                'USE tnt_testbeta' => [1044],
                'CREATE TABLE should_fail (id INT)' => [1142],
                'CREATE DATABASE tnt_should_fail' => [1044],
            ] as $sql => $codes
        ) {
            try {
                $pdo->exec($sql);
                $this->fail("Runtime account was allowed: {$sql}");
            } catch (PDOException $e) {
                $this->assertContains((int)($e->errorInfo[1] ?? 0), $codes, $sql . ' -> ' . $e->getMessage());
            }
        }
    }

    public function testBadTenantCredentialsGive503AndNoSecretsInLogs(): void
    {
        $wrongPassword = 'wrong-password-' . bin2hex(random_bytes(8));
        TestTenants::register(TestTenants::ALPHA, 'active', 2, ['app_password' => $wrongPassword]);
        Cache::clear('tenant_registry');
        Log::setConfig('capture', [
            'className' => ArrayLog::class,
            'levels' => ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'],
            'formatter' => ['className' => RedactingJsonFormatter::class],
        ]);

        try {
            $this->resolve($this->request($this->alpha['host']));
            $this->fail('expected TenantUnavailableException');
        } catch (TenantUnavailableException $e) {
            $this->assertStringNotContainsString($wrongPassword, $e->getMessage());
        }
        $this->assertNothingActive();

        $engine = Log::engine('capture');
        assert($engine instanceof ArrayLog);
        $logs = implode("\n", $engine->read());
        $this->assertStringContainsString('Tenant database connection failed', $logs);
        $this->assertStringContainsString($this->alpha['uuid'], $logs);
        $this->assertStringNotContainsString($wrongPassword, $logs);
        $this->assertStringNotContainsString('v1:', $logs, 'ciphertext must not be logged');
    }

    public function testTenantScopeRunsJobsPerTenantAndAlwaysCleansUp(): void
    {
        $scope = new TenantScope(TenancyFactory::registry(), TenancyFactory::cipher());
        $db = static fn(TenantContext $t): string => (string)TenantConnectionManager::connection()
            ->execute('SELECT DATABASE()')->fetchColumn(0);

        $this->assertSame('tnt_testalpha', $scope->run($this->alpha['uuid'], $db));
        $this->assertNothingActive();
        $this->assertSame('tnt_testbeta', $scope->run($this->beta['uuid'], $db));
        $this->assertNothingActive();

        try {
            $scope->run($this->alpha['uuid'], function (): void {
                TenantConnectionManager::connection();
                throw new RuntimeException('job failed');
            });
        } catch (RuntimeException) {
        }
        $this->assertNothingActive();

        $this->expectException(LogicException::class);
        $scope->run($this->alpha['uuid'], fn() => $scope->run($this->beta['uuid'], $db));
    }

    public function testTenantScopeAppliesStatusPolicy(): void
    {
        TestTenants::register(TestTenants::BETA, 'suspended', 2);
        Cache::clear('tenant_registry');
        $this->expectException(TenantSuspendedException::class);
        (new TenantScope(TenancyFactory::registry(), TenancyFactory::cipher()))->run($this->beta['uuid'], fn() => null);
    }

    public function testTenantScopeUnknownUuid(): void
    {
        $this->expectException(TenantNotFoundException::class);
        (new TenantScope(TenancyFactory::registry(), TenancyFactory::cipher()))->run('no-such-uuid', fn() => null);
    }
}
