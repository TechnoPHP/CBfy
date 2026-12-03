<?php
declare(strict_types=1);

namespace App\Test\TestCase\Tenancy;

use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Tenancy\Registry\CachedTenantRegistry;
use App\Tenancy\Registry\DatabaseTenantRegistry;
use App\Tenancy\Registry\TenantRegistryWriter;
use App\Tenancy\TenancyFactory;
use App\Tenancy\TenantStatus;
use Cake\Cache\Cache;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Registry writer (push API and provision-dev share it). Core test DB only; no tenant DBs needed.
 */
class TenantRegistryWriterTest extends TestCase
{
    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    private const APP_PW = 'app-password-0123456789';
    private const MIG_PW = 'mig-password-0123456789';

    private TenantRegistryWriter $writer;

    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('tenant_registry');
        $this->writer = TenancyFactory::writer();
        $db = ConnectionManager::get('test');
        assert($db instanceof Connection);
        $this->db = $db;
    }

    /**
     * @param array<string, mixed> $overrides Overrides.
     * @return array<string, mixed>
     */
    public static function payload(array $overrides = [], string $db = 'tnt_shop', string $host = 'shop.example.com'): array
    {
        return $overrides + [
            'registry_version' => 1,
            'display_name' => 'Shop',
            'status' => 'active',
            'database' => [
                'name' => $db,
                'host' => 'db.internal',
                'port' => 3306,
                'app_user' => $db . '_app',
                'app_password' => self::APP_PW,
                'migrator_user' => $db . '_mig',
                'migrator_password' => self::MIG_PW,
            ],
            'domains' => [['host' => $host, 'type' => 'custom', 'primary' => true, 'active' => true]],
        ];
    }

    private function expectApiError(callable $fn, string $code, int $status): ApiException
    {
        try {
            $fn();
        } catch (ApiException $e) {
            $this->assertSame($code, $e->getErrorCode());
            $this->assertSame($status, $e->getCode());

            return $e;
        }
        $this->fail("Expected {$code}");
    }

    public function testCreatesTenantWithEncryptedPasswordsAndNormalisedHosts(): void
    {
        $result = $this->writer->apply('uuid-1', self::payload([
            'domains' => [
                ['host' => 'Shop.Example.COM.', 'type' => 'custom', 'primary' => true],
                ['host' => 'shop.test.local', 'type' => 'platform_subdomain', 'primary' => false],
            ],
        ]));
        $this->assertSame(['result' => 'applied', 'registry_version' => 1], $result);

        $row = $this->db->execute('SELECT * FROM tenants WHERE uuid = :u', ['u' => 'uuid-1'])->fetch('assoc');
        $this->assertIsArray($row);
        $this->assertSame('tnt_shop', $row['db_name']);
        $this->assertStringStartsWith('v1:', $row['db_app_password_enc']);
        $this->assertStringNotContainsString(self::APP_PW, (string)json_encode($row));
        $this->assertStringNotContainsString(self::MIG_PW, (string)json_encode($row));
        $this->assertSame(self::APP_PW, TenancyFactory::cipher()->decrypt($row['db_app_password_enc']));

        $record = (new DatabaseTenantRegistry('test'))->findByHost('shop.example.com');
        $this->assertNotNull($record);
        $this->assertSame('shop.example.com', $record->primaryHost);
        $this->assertNotNull((new DatabaseTenantRegistry('test'))->findByHost('shop.test.local'));
    }

    public function testOlderOrEqualVersionIsIgnored(): void
    {
        $this->writer->apply('uuid-1', self::payload(['registry_version' => 5]));
        $result = $this->writer->apply('uuid-1', self::payload(['registry_version' => 5, 'status' => 'suspended']));
        $this->assertSame(['result' => 'ignored_stale', 'registry_version' => 5], $result);
        $result = $this->writer->apply('uuid-1', self::payload(['registry_version' => 4, 'status' => 'suspended']));
        $this->assertSame('ignored_stale', $result['result']);

        $this->assertSame(
            TenantStatus::Active,
            (new DatabaseTenantRegistry('test'))->findByUuid('uuid-1')?->status,
        );
    }

    public function testUpdateWithoutDatabaseBlockKeepsCredentials(): void
    {
        $this->writer->apply('uuid-1', self::payload());
        $before = $this->db->execute('SELECT db_app_password_enc FROM tenants')->fetchColumn(0);

        $update = self::payload(['registry_version' => 2, 'status' => 'suspended']);
        unset($update['database']);
        $this->writer->apply('uuid-1', $update);

        $row = $this->db->execute('SELECT status, db_app_password_enc FROM tenants')->fetch('assoc');
        $this->assertIsArray($row);
        $this->assertSame('suspended', $row['status']);
        $this->assertSame($before, $row['db_app_password_enc']);
    }

    public function testDatabaseNameIsImmutable(): void
    {
        $this->writer->apply('uuid-1', self::payload());
        $this->expectApiError(
            fn() => $this->writer->apply('uuid-1', self::payload(['registry_version' => 2], 'tnt_other')),
            ErrorCode::CONFLICT,
            409,
        );
    }

    public function testHostOwnedByAnotherTenantIsRefused(): void
    {
        $this->writer->apply('uuid-1', self::payload());
        $e = $this->expectApiError(
            fn() => $this->writer->apply('uuid-2', self::payload([], 'tnt_two', 'SHOP.example.com')),
            ErrorCode::CONFLICT,
            409,
        );
        $this->assertSame(['hosts' => ['shop.example.com']], $e->getDetails());
        $this->assertSame(1, (int)$this->db->execute('SELECT COUNT(*) FROM tenants')->fetchColumn(0));
    }

    public function testDatabaseNameOwnedByAnotherTenantIsRefused(): void
    {
        $this->writer->apply('uuid-1', self::payload());
        $this->expectApiError(
            fn() => $this->writer->apply('uuid-2', self::payload([], 'tnt_shop', 'other.example.com')),
            ErrorCode::CONFLICT,
            409,
        );
    }

    public function testDomainsAreReplacedAndOldHostsStopResolving(): void
    {
        $this->writer->apply('uuid-1', self::payload());
        $this->writer->apply('uuid-1', self::payload([
            'registry_version' => 2,
            'domains' => [['host' => 'new.example.com', 'type' => 'custom', 'primary' => true]],
        ]));
        $registry = new DatabaseTenantRegistry('test');
        $this->assertNull($registry->findByHost('shop.example.com'));
        $this->assertNotNull($registry->findByHost('new.example.com'));
    }

    public function testInactiveDomainDoesNotResolve(): void
    {
        $this->writer->apply('uuid-1', self::payload([
            'domains' => [
                ['host' => 'shop.example.com', 'type' => 'custom', 'primary' => true],
                ['host' => 'old.example.com', 'type' => 'custom', 'primary' => false, 'active' => false],
            ],
        ]));
        $this->assertNull((new DatabaseTenantRegistry('test'))->findByHost('old.example.com'));
    }

    public function testAcceptedPushInvalidatesCacheForOldAndNewHosts(): void
    {
        $registry = TenancyFactory::registry();
        $this->writer->apply('uuid-1', self::payload());
        $this->assertSame(TenantStatus::Active, $registry->findByHost('shop.example.com')?->status);

        $this->writer->apply('uuid-1', self::payload(['registry_version' => 2, 'status' => 'suspended']));
        $this->assertSame(TenantStatus::Suspended, $registry->findByHost('shop.example.com')?->status);
        $this->assertNull(Cache::read(CachedTenantRegistry::hostKey('never-looked-up.example.com'), 'tenant_registry'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        $p = self::payload();
        $noPrimary = $p;
        $noPrimary['domains'][0]['primary'] = false;
        $sameUsers = $p;
        $sameUsers['database']['migrator_user'] = $p['database']['app_user'];
        $badDb = $p;
        $badDb['database']['name'] = 'shop; DROP DATABASE x';
        $shortPw = $p;
        $shortPw['database']['app_password'] = 'short';
        $longUser = $p;
        $longUser['database']['app_user'] = str_repeat('u', 33);

        return [
            'version missing' => [['registry_version' => null] + $p, 'registry_version'],
            'bad status' => [['status' => 'live'] + $p, 'status'],
            'no domains' => [['domains' => []] + $p, 'domains'],
            'invalid host' => [['domains' => [['host' => 'not a host', 'type' => 'custom', 'primary' => true]]] + $p, 'domains'],
            'platform host' => [['domains' => [['host' => 'localhost', 'type' => 'custom', 'primary' => true]]] + $p, 'domains'],
            'bad type' => [['domains' => [['host' => 'a.example.com', 'type' => 'other', 'primary' => true]]] + $p, 'domains'],
            'no primary' => [$noPrimary, 'domains'],
            'same users' => [$sameUsers, 'database'],
            'bad db name' => [$badDb, 'database'],
            'short password' => [$shortPw, 'database'],
            'user too long' => [$longUser, 'database'],
            'new tenant without database' => [['database' => null] + $p, 'database'],
        ];
    }

    /**
     * @param array<string, mixed> $payload Payload.
     */
    #[DataProvider('invalidPayloads')]
    public function testValidation(array $payload, string $field): void
    {
        $e = $this->expectApiError(fn() => $this->writer->apply('uuid-1', $payload), ErrorCode::VALIDATION_FAILED, 422);
        $this->assertArrayHasKey($field, $e->getDetails()['fields']);
        $this->assertStringNotContainsString(self::APP_PW, (string)json_encode($e->getDetails()));
        $this->assertSame(0, (int)$this->db->execute('SELECT COUNT(*) FROM tenants')->fetchColumn(0));
    }

    public function testInvalidUuidIsRejected(): void
    {
        $this->expectApiError(fn() => $this->writer->apply('../etc', self::payload()), ErrorCode::VALIDATION_FAILED, 422);
    }
}
