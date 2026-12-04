<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Settings\Integration\SmtpTester;
use App\Settings\Integration\StorageTester;
use App\Settings\Integration\TestResult;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use Cake\Core\Configure;
use Cake\Log\Engine\ArrayLog;
use Cake\Log\Log;
use Cake\TestSuite\TestEmailTransport;
use SensitiveParameter;

/**
 * Store integrations (Phase 04): secrets are write-only and never leak; storage stays on the
 * platform bucket and the store's folder; tests are safe and rate-limited; store email routing.
 */
class IntegrationsApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;
    private const B = TestTenants::BETA;
    private const PASSWORD_VALUE = 'Sm7p-Very-Private-Value';

    private string $owner;

    /**
     * @var list<array<string, mixed>>
     */
    private array $testerCalls = [];

    private bool $testerOk = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
        $calls = &$this->testerCalls;
        $ok = &$this->testerOk;
        $this->mockService(SmtpTester::class, function () use (&$calls, &$ok) {
            return new class ($calls, $ok) extends SmtpTester {
                /**
                 * @param list<array<string, mixed>> $calls
                 */
                public function __construct(private array &$calls, private bool &$ok)
                {
                }

                public function test(string $tenantUuid, array $settings, #[SensitiveParameter] array $secrets, ?string $recipient): TestResult
                {
                    $this->calls[] = ['tenant' => $tenantUuid, 'settings' => $settings, 'secrets' => $secrets, 'recipient' => $recipient];

                    return $this->ok ? TestResult::ok('Connected and signed in.') : TestResult::failed('The mail server refused the sign-in.');
                }
            };
        });
        Log::setConfig('capture', ['className' => ArrayLog::class, 'levels' => []]);
    }

    protected function tearDown(): void
    {
        Log::drop('capture');
        Configure::write('Storage.s3.bucket', null);
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function smtpBody(array $extra = []): array
    {
        return array_replace_recursive([
            'enabled' => true,
            'settings' => [
                'host' => 'smtp.alpha.test', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailer',
                'from_name' => 'Alpha', 'from_email' => 'no-reply@alpha.test',
            ],
            'secrets' => ['password' => self::PASSWORD_VALUE],
        ], $extra);
    }

    private function assertNoSecretAnywhere(): void
    {
        $sealed = (string)($this->rows(self::A, "SELECT secrets_enc FROM integration_configurations WHERE integration_code = 'smtp'")[0]['secrets_enc'] ?? '');
        $haystacks = [
            'response' => (string)$this->_response->getBody(),
            'audit' => json_encode($this->rows(self::A, 'SELECT * FROM audit_events'), JSON_THROW_ON_ERROR),
            'logs' => json_encode(Log::engine('capture')?->read() ?? [], JSON_THROW_ON_ERROR),
        ];
        foreach ($haystacks as $where => $text) {
            $this->assertStringNotContainsString(self::PASSWORD_VALUE, $text, "plain secret in {$where}");
            if ($sealed !== '') {
                $this->assertStringNotContainsString(substr($sealed, 3, 40), $text, "ciphertext in {$where}");
            }
        }
    }

    public function testListShowsEveryIntegrationWithSafeStatus(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/integrations', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $data = $this->json()['data'];
        $this->assertSame(['storage', 'smtp', 'google_maps', 'google_analytics'], array_column($data, 'code'));
        $this->assertSame(['not_configured'], array_values(array_unique(array_column($data, 'status'))));
        $this->assertSame(['password' => ['label' => 'Password', 'configured' => false]], $data[1]['secrets']);
        $this->assertNotEmpty($this->json()['meta']['upcoming']);
    }

    public function testSecretsAreWriteOnly(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(), ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $data = $this->json()['data'];
        $this->assertSame([true, 'configured', true], [$data['enabled'], $data['status'], $data['secrets']['password']['configured']]);
        $this->assertNoSecretAnywhere();

        $row = $this->rows(self::A, "SELECT secrets_enc, secret_fields FROM integration_configurations WHERE integration_code = 'smtp'")[0];
        $this->assertStringStartsWith('v1:', (string)$row['secrets_enc']);
        $this->assertStringNotContainsString(self::PASSWORD_VALUE, (string)$row['secrets_enc']);
        $this->assertSame(['password'], json_decode((string)$row['secret_fields'], true));

        // Empty secret = keep; settings change still saved.
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', ['settings' => ['port' => 2525], 'secrets' => ['password' => '']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertTrue($this->json()['data']['secrets']['password']['configured']);
        $this->assertSame((string)$row['secrets_enc'], (string)$this->rows(self::A, "SELECT secrets_enc FROM integration_configurations WHERE integration_code = 'smtp'")[0]['secrets_enc']);

        $this->call(self::A, 'get', '/api/v1/admin/integrations/smtp', [], ['STAFFSESSID' => $this->owner]);
        $this->assertNoSecretAnywhere();
        $actions = array_column($this->rows(self::A, "SELECT action FROM audit_events WHERE action LIKE 'integration.%' ORDER BY id"), 'action');
        $this->assertSame(['integration.updated', 'integration.secret_replaced', 'integration.updated'], $actions);
    }

    public function testTheServerUsesTheSecretAndReportsSafely(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(), ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', ['recipient' => 'me@alpha.test'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame(['ok' => true, 'message' => 'Connected and signed in.'], $this->json()['data']['result']);
        $this->assertSame('ok', $this->json()['data']['integration']['last_test']['status']);
        $this->assertSame(self::PASSWORD_VALUE, $this->testerCalls[0]['secrets']['password'], 'decrypted on the server only');
        $this->assertSame($this->stores[self::A]['uuid'], $this->testerCalls[0]['tenant']);
        $this->assertSame('me@alpha.test', $this->testerCalls[0]['recipient']);
        $this->assertNoSecretAnywhere();

        $this->testerOk = false;
        $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(['ok' => false, 'message' => 'The mail server refused the sign-in.'], $this->json()['data']['result']);
        $this->assertSame('error', $this->json()['data']['integration']['status']);

        // A new setting clears the old result (it no longer describes this configuration).
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', ['settings' => ['host' => 'smtp2.alpha.test']], ['STAFFSESSID' => $this->owner]);
        $this->assertNull($this->json()['data']['last_test']);
    }

    public function testTestsAreRateLimited(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(), ['STAFFSESSID' => $this->owner]);
        for ($i = 0; $i < 5; $i++) {
            $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(200);
        }
        $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(429);
        $this->assertHeader('Retry-After', '600');
    }

    public function testEnablingNeedsACompleteConfiguration(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', ['enabled' => true, 'settings' => ['host' => 'smtp.alpha.test']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('from_name', $this->json()['error']['details']['fields']['enabled'][0]);
        $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', ['secrets' => ['api_key' => 'x']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/nope', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
    }

    public function testRemoveCredential(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(), ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'delete', '/api/v1/admin/integrations/smtp/credential', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $data = $this->json()['data'];
        $this->assertSame([false, false], [$data['enabled'], $data['secrets']['password']['configured']]);
        $this->assertNull($this->rows(self::A, "SELECT secrets_enc FROM integration_configurations WHERE integration_code = 'smtp'")[0]['secrets_enc']);
        $this->assertSame(1, $this->countRows(self::A, "SELECT COUNT(*) FROM audit_events WHERE action = 'integration.secret_removed'"));
    }

    public function testACopiedSecretCannotBeUsedByAnotherStore(): void
    {
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(), ['STAFFSESSID' => $this->owner]);
        $row = $this->rows(self::A, "SELECT * FROM integration_configurations WHERE integration_code = 'smtp'")[0];
        $now = gmdate('Y-m-d H:i:s');
        TestTenants::pdo(self::B)->prepare(
            'INSERT INTO integration_configurations (integration_code, enabled, environment, status, settings, secrets_enc, secret_fields, created, modified)'
            . ' VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?)',
        )->execute(['smtp', $row['environment'], 'configured', $row['settings'], $row['secrets_enc'], $row['secret_fields'], $now, $now]);
        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(self::B, 'owner@beta.test');

        $this->call(self::B, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(503);
        $this->assertSame([], $this->testerCalls, 'the secret was never handed to a tester');
        $this->assertNoSecretAnywhere();

        // And beta's admin sees nothing of alpha through the API.
        $this->call(self::B, 'get', '/api/v1/admin/integrations/smtp', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(401);
    }

    public function testStorageIsThePlatformBucketAndTheStoreFolder(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/integrations/storage', [], ['STAFFSESSID' => $this->owner]);
        $readOnly = $this->json()['data']['read_only'];
        $this->assertSame([null, $this->stores[self::A]['uuid'] . '/', false], [$readOnly['bucket'], $readOnly['folder'], $readOnly['configured_on_server']]);

        Configure::write('Storage.s3.bucket', 'platform-bucket');
        $this->call(self::A, 'get', '/api/v1/admin/integrations/storage', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('platform-bucket', $this->json()['data']['read_only']['bucket']);

        // Bucket / folder cannot be set by the store.
        $this->call(self::A, 'put', '/api/v1/admin/integrations/storage', ['settings' => ['bucket' => 'mine', 'folder' => 'other-store/']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/storage', ['settings' => ['max_upload_mb' => 20, 'allowed_types' => ['jpg', 'webp'], 'delivery' => 'signed']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame([20, ['jpg', 'webp'], 'signed'], array_values($this->json()['data']['settings']));
    }

    public function testStorageTestWithoutAServerBucketFailsSafely(): void
    {
        $this->mockService(StorageTester::class, fn() => new StorageTester());
        $this->call(self::A, 'post', '/api/v1/admin/integrations/storage/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame(['ok' => false, 'message' => 'Storage is not configured on the server. Ask the platform administrator.'], $this->json()['data']['result']);
    }

    public function testMapsAndAnalyticsArePublicIdentifiers(): void
    {
        $key = 'AIza' . str_repeat('B', 35);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/google_maps', ['enabled' => true, 'settings' => ['browser_key' => $key]], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame($key, $this->json()['data']['settings']['browser_key'], 'public browser key is shown');
        $this->assertSame([], $this->json()['data']['secrets']);
        $this->call(self::A, 'post', '/api/v1/admin/integrations/google_maps/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);

        $this->call(self::A, 'put', '/api/v1/admin/integrations/google_analytics', ['enabled' => true, 'settings' => ['measurement_id' => 'UA-1']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/google_analytics', ['enabled' => true, 'settings' => ['measurement_id' => 'G-ABCDE12345']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertTrue($this->json()['data']['settings']['require_consent']);
    }

    public function testPermissions(): void
    {
        $this->createStaff(self::A, 'viewer@alpha.test', 'custom_int_viewers');
        TestTenants::pdo(self::A)->exec("INSERT INTO role_permissions (role_id, permission) SELECT id, 'integrations.view' FROM roles WHERE code = 'custom_int_viewers'");
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $this->call(self::A, 'get', '/api/v1/admin/integrations/smtp', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(200);
        foreach (
            [
                ['put', '/api/v1/admin/integrations/smtp'], ['post', '/api/v1/admin/integrations/smtp/test'],
                ['delete', '/api/v1/admin/integrations/smtp/credential'],
            ] as [$method, $path]
        ) {
            $this->call(self::A, $method, $path, [], ['STAFFSESSID' => $viewer]);
            $this->assertResponseCode(403, "{$method} {$path}");
        }
    }

    public function testStoreEmailUsesTheStoreSmtpOnlyWhenEnabledAndTested(): void
    {
        // Not enabled: platform transport (captured by the test transport).
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $this->assertMailSentTo('owner@alpha.test');

        // Enabled and tested against an unreachable server: the store SMTP is used, the send
        // fails, nothing is sent from the platform address and the integration shows the error.
        $this->call(self::A, 'put', '/api/v1/admin/integrations/smtp', $this->smtpBody(['settings' => ['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none']]), ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'post', '/api/v1/admin/integrations/smtp/test', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('ok', $this->json()['data']['integration']['last_test']['status']);
        TestEmailTransport::clearMessages();
        $this->call(self::A, 'post', '/api/v1/admin/auth/password/forgot', ['email' => 'owner@alpha.test']);
        $this->assertResponseCode(202);
        $this->assertNoMailSent();
        $status = $this->rows(self::A, "SELECT status, last_test_status FROM integration_configurations WHERE integration_code = 'smtp'")[0];
        $this->assertSame(['error', 'failed'], [$status['status'], $status['last_test_status']]);
        $this->assertNoSecretAnywhere();
    }
}
