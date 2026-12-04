<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestSuite\TestTenants;
use Cake\Cache\Cache;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * End-to-end HTTP behaviour per host and tenant status (status policy, state pages,
 * GET /api/v1/tenant, readiness on tenant hosts, no DB details in responses).
 */
class TenantHttpTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Tenants', 'app.TenantDomains'];

    protected function setUp(): void
    {
        parent::setUp();
        TestTenants::requireDatabases();
        Cache::clear('tenant_registry');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $this->assertContentType('application/json');

        return json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertNoDatabaseDetails(): void
    {
        $body = (string)$this->_response->getBody();
        foreach (['tnt_test', 'db_', 'password', '_app', '_mig', 'v1:'] as $needle) {
            $this->assertStringNotContainsString($needle, $body, "response leaks '{$needle}'");
        }
    }

    public function testTenantEndpointReturnsTheStoreForThisHostOnly(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA);
        $beta = TestTenants::register(TestTenants::BETA);

        $this->get("http://{$alpha['host']}/api/v1/tenant");
        $this->assertResponseCode(200);
        $this->assertSame(
            [
                'display_name' => 'Alpha Test Store', 'status' => 'active', 'host' => $alpha['host'], 'primary_host' => $alpha['host'],
                // Phase 04: the store's own storefront switch.
                'storefront' => ['status' => 'open', 'maintenance_message' => null],
            ],
            $this->json()['data'],
        );
        $this->assertNoDatabaseDetails();

        $this->get("http://{$beta['host']}/api/v1/tenant");
        $this->assertSame('Beta Test Store', $this->json()['data']['display_name']);
    }

    public function testPlatformHostHasNoTenant(): void
    {
        $this->get('/api/v1/tenant');
        $this->assertResponseCode(404);
        $this->assertSame('TENANT_NOT_FOUND', $this->json()['error']['code']);
    }

    public function testUnknownHostApiAndHtml(): void
    {
        $this->get('http://nobody.test.local/api/v1/health/live');
        $this->assertResponseCode(404);
        $this->assertSame('TENANT_NOT_FOUND', $this->json()['error']['code']);

        $this->get('http://nobody.test.local/');
        $this->assertResponseCode(404);
        $this->assertResponseContains('Store not found');
        $this->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertResponseContains('noindex');
    }

    public function testSuspendedStoreIsBlockedEverywhere(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA, 'suspended');

        $this->get("http://{$alpha['host']}/api/v1/tenant");
        $this->assertResponseCode(503);
        $this->assertSame('TENANT_SUSPENDED', $this->json()['error']['code']);
        $this->assertHeader('Retry-After', '300');

        $this->get("http://{$alpha['host']}/api/v1/health/ready");
        $this->assertResponseCode(503);

        $this->get("http://{$alpha['host']}/admin");
        $this->assertResponseCode(503);
        $this->assertResponseContains('Alpha Test Store is temporarily unavailable');
        $this->assertHeader('Retry-After', '300');
        $this->assertNoDatabaseDetails();
    }

    public function testProvisioningAndErrorStoresAreUnavailable(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA, 'provisioning');
        $this->get("http://{$alpha['host']}/api/v1/tenant");
        $this->assertResponseCode(503);
        $this->assertSame('TENANT_UNAVAILABLE', $this->json()['error']['code']);

        $this->get("http://{$alpha['host']}/admin");
        $this->assertResponseCode(503);
        $this->assertResponseContains('is being set up');

        $beta = TestTenants::register(TestTenants::BETA, 'error');
        $this->get("http://{$beta['host']}/");
        $this->assertResponseCode(503);
        $this->assertResponseContains('temporarily unavailable');
    }

    public function testTerminatedStoreLooksLikeUnknown(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA, 'terminated');
        $this->get("http://{$alpha['host']}/admin");
        $this->assertResponseCode(404);
        $this->assertResponseContains('Store not found');
        $this->assertResponseNotContains('Alpha');
    }

    public function testReadinessOnTenantHostChecksTheTenantDatabase(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA);
        $this->get("http://{$alpha['host']}/api/v1/health/ready");
        $this->assertResponseCode(200);
        $names = array_column($this->json()['data']['checks'], 'status', 'name');
        $this->assertSame(['database' => 'ok', 'tenant_database' => 'ok'], $names);
        $this->assertNoDatabaseDetails();

        $this->get('/api/v1/health/ready');
        $this->assertSame(['database'], array_column($this->json()['data']['checks'], 'name'));
    }

    public function testReadinessReportsUnreachableTenantDatabaseWithoutSecrets(): void
    {
        $wrong = 'wrong-password-' . bin2hex(random_bytes(8));
        $alpha = TestTenants::register(TestTenants::ALPHA, 'active', 1, ['app_password' => $wrong]);

        $this->get("http://{$alpha['host']}/api/v1/health/ready");
        $this->assertResponseCode(503);
        $checks = array_column($this->json()['error']['details']['checks'], 'status', 'name');
        $this->assertSame('fail', $checks['tenant_database']);
        $this->assertResponseNotContains($wrong);
        $this->assertNoDatabaseDetails();
    }

    public function testSpoofedForwardedHostCannotSwitchStore(): void
    {
        $alpha = TestTenants::register(TestTenants::ALPHA);
        $beta = TestTenants::register(TestTenants::BETA);
        $this->configRequest(['headers' => ['X-Forwarded-Host' => $beta['host'], 'X-Tenant-Id' => $beta['uuid']]]);
        $this->get("http://{$alpha['host']}/api/v1/tenant?tenant={$beta['uuid']}");
        $this->assertSame('Alpha Test Store', $this->json()['data']['display_name']);
    }
}
