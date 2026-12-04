<?php
declare(strict_types=1);

namespace App\Test\TestSuite;

use App\Auth\PasswordHasher;
use Cake\Cache\Cache;
use Cake\Chronos\Chronos;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\TestSuite\TestEmailTransport;
use Cake\Utility\Text;
use PDO;

/**
 * Base for Phase 03 HTTP tests against the REAL test tenant databases (tnt_testalpha,
 * tnt_testbeta): both stores registered and migrated (Phase 03 schema + roles), auth tables
 * emptied before every test, mail captured by Cake's test transport.
 *
 * Requests go to the store host (`http://alpha.test.local/...`), carry a valid CSRF token unless
 * a test turns it off, and send only the cookies a test passes explicitly, so every test states
 * exactly which session it uses.
 */
abstract class AuthTestCase extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    public const PASSWORD = 'Test-Password-0123';

    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    /**
     * @var array<string, array{uuid: string, host: string, db: string}>
     */
    protected array $stores = [];

    private static bool $migrated = false;

    private Chronos $startTime;

    protected function setUp(): void
    {
        parent::setUp();
        TestTenants::requireDatabases();
        Cache::clear('tenant_registry');
        Cache::clear('rate_limit');
        $this->startTime = Chronos::now();
        foreach ([TestTenants::ALPHA, TestTenants::BETA] as $key) {
            $this->stores[$key] = TestTenants::register($key);
        }
        if (!self::$migrated) {
            TestTenants::migrate(TestTenants::ALPHA);
            TestTenants::migrate(TestTenants::BETA);
            self::$migrated = true;
        }
        TestTenants::truncateAuthTables(TestTenants::ALPHA);
        TestTenants::truncateAuthTables(TestTenants::BETA);
    }

    protected function tearDown(): void
    {
        Chronos::setTestNow($this->startTime);
        parent::tearDown();
    }

    /**
     * Moves the frozen clock forward.
     *
     * @param int $seconds Seconds.
     * @return void
     */
    protected function travel(int $seconds): void
    {
        Chronos::setTestNow(Chronos::now()->addSeconds($seconds));
    }

    /**
     * @param string $store ALPHA / BETA.
     * @param string $method get|post|patch|put|delete.
     * @param string $path Path.
     * @param array<string, mixed> $data JSON body.
     * @param array<string, string> $cookies Cookies to send.
     * @param bool $csrf Send a valid CSRF token.
     * @return void
     */
    protected function call(
        string $store,
        string $method,
        string $path,
        array $data = [],
        array $cookies = [],
        bool $csrf = true,
    ): void {
        $this->_request = [];
        $this->_cookie = [];
        $this->_csrfToken = false;
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
        if ($csrf) {
            // Double submit exactly like the admin SPA: csrfToken cookie + X-CSRF-Token header.
            $token = (new CsrfProtectionMiddleware())->createToken();
            $this->cookie('csrfToken', $token);
            $headers['X-CSRF-Token'] = $token;
        }
        foreach ($cookies as $name => $value) {
            $this->cookie($name, $value);
        }
        $this->configRequest([
            'headers' => $headers,
            'input' => in_array($method, ['get', 'delete'], true) ? '' : json_encode($data, JSON_THROW_ON_ERROR),
        ]);
        $url = 'http://' . $this->stores[$store]['host'] . $path;
        match ($method) {
            'get' => $this->get($url),
            'post' => $this->post($url),
            'patch' => $this->patch($url),
            'delete' => $this->delete($url),
            'put' => $this->put($url),
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(): array
    {
        $this->assertContentType('application/json');

        return json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return string Error code of the last response.
     */
    protected function errorCode(): string
    {
        return (string)($this->json()['error']['code'] ?? '');
    }

    /**
     * @param string $name Cookie name.
     * @return string|null Value set by the last response.
     */
    protected function responseCookie(string $name): ?string
    {
        $cookie = $this->_response->getCookie($name);

        return is_array($cookie) && ($cookie['value'] ?? '') !== '' ? (string)$cookie['value'] : null;
    }

    /**
     * A store-defined role (Addendum B: only Super Admin is built in). Created directly in the test
     * store when missing; roles other than Super Admin are removed between tests.
     *
     * @param string $store Store.
     * @param string $code Role code, e.g. `store_manager`.
     * @param list<string> $permissions Permissions (never reserved ones).
     * @return int Role id.
     */
    protected function ensureRole(string $store, string $code, array $permissions = ['account.self']): int
    {
        $pdo = TestTenants::pdo($store);
        $id = (int)$pdo->query('SELECT id FROM roles WHERE code = ' . $pdo->quote($code))->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO roles (code, name, description, scope, is_system, sort_order, created, modified)'
            . " VALUES (?, ?, NULL, 'store', 0, 1000, ?, ?)",
        )->execute([$code, ucwords(str_replace('_', ' ', $code)), $now, $now]);
        $id = (int)$pdo->lastInsertId();
        foreach ($permissions as $permission) {
            $pdo->prepare('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)')->execute([$id, $permission]);
        }

        return $id;
    }

    /**
     * Inserts a store admin directly (password hashed with argon2id). A missing role (other than
     * Super Admin) is created with ensureRole().
     *
     * @param string $store Store.
     * @param string $email Email.
     * @param string $role Role code.
     * @param string $status Status.
     * @param string|null $password Password (null = no password yet).
     * @return array{id: int, uuid: string}
     */
    protected function createStaff(
        string $store,
        string $email,
        string $role = 'super_admin',
        string $status = 'active',
        ?string $password = self::PASSWORD,
    ): array {
        $pdo = TestTenants::pdo($store);
        $roleId = $this->ensureRole($store, $role);
        $uuid = Text::uuid();
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO staff_users (uuid, email, name, password_hash, status, role_id, failed_logins, created, modified)'
            . ' VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)',
        )->execute([
            $uuid, $email, ucfirst((string)strstr($email, '@', true)),
            $password === null ? null : PasswordHasher::hash($password), $status, $roleId, $now, $now,
        ]);

        return ['id' => (int)$pdo->lastInsertId(), 'uuid' => $uuid];
    }

    /**
     * @param string $store Store.
     * @param string $email Email.
     * @param string $status Status.
     * @return array{id: int, uuid: string}
     */
    protected function createCustomer(string $store, string $email, string $status = 'active'): array
    {
        $pdo = TestTenants::pdo($store);
        $uuid = Text::uuid();
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO customers (uuid, email, first_name, last_name, password_hash, status, failed_logins, created, modified)'
            . ' VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)',
        )->execute([$uuid, $email, 'Cara', 'Customer', PasswordHasher::hash(self::PASSWORD), $status, $now, $now]);

        return ['id' => (int)$pdo->lastInsertId(), 'uuid' => $uuid];
    }

    /**
     * Signs a store admin in and returns the STAFFSESSID value.
     *
     * @param string $store Store.
     * @param string $email Email.
     * @param string $password Password.
     * @return string
     */
    protected function loginStaff(string $store, string $email, string $password = self::PASSWORD): string
    {
        $this->call($store, 'post', '/api/v1/admin/auth/login', ['email' => $email, 'password' => $password]);
        $this->assertResponseCode(200);

        return (string)$this->responseCookie('STAFFSESSID');
    }

    /**
     * Signs a customer in and returns the CUSTSESSID value.
     *
     * @param string $store Store.
     * @param string $email Email.
     * @return string
     */
    protected function loginCustomer(string $store, string $email): string
    {
        $this->call($store, 'post', '/api/v1/customer/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertResponseCode(200);

        return (string)$this->responseCookie('CUSTSESSID');
    }

    /**
     * @param string $store Store.
     * @param string $sql Query.
     * @return list<array<string, mixed>>
     */
    protected function rows(string $store, string $sql): array
    {
        $stmt = TestTenants::pdo($store)->query($sql);

        return $stmt === false ? [] : array_values($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param string $store Store.
     * @param string $sql Query.
     * @return int
     */
    protected function countRows(string $store, string $sql): int
    {
        return (int)TestTenants::pdo($store)->query($sql)->fetchColumn();
    }

    /**
     * Raw token from the most recent captured email link (#token=...).
     *
     * @return string
     */
    protected function lastMailedToken(): string
    {
        $messages = TestEmailTransport::getMessages();
        $this->assertNotEmpty($messages, 'No email was sent.');
        $body = implode("\n", end($messages)->getBody());
        $this->assertMatchesRegularExpression('/#token=([A-Za-z0-9_-]{43})/', $body);
        preg_match('/#token=([A-Za-z0-9_-]{43})/', $body, $m);

        return $m[1];
    }
}
