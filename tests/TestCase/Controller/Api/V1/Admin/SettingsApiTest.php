<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;

/**
 * Store settings, addresses, history and dashboard (Phase 04) on real tenant databases.
 */
class SettingsApiTest extends AuthTestCase
{
    private const A = TestTenants::ALPHA;
    private const B = TestTenants::BETA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    public function testDefaultsAndOptions(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/settings', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $data = $this->json()['data'];
        $this->assertSame(['locale' => 'en_IN', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR'], $data['values']['regional']);
        $this->assertSame('open', $data['values']['storefront']['status']);
        $this->assertArrayHasKey('INR', $data['options']['currencies']);
        $this->assertContains('Asia/Kolkata', $data['options']['timezones']);
        $this->assertSame('Business name', $data['fields']['general']['business_name']['label']);
    }

    public function testUpdateValidatesAndAudits(): void
    {
        $this->call(self::A, 'patch', '/api/v1/admin/settings', [
            'general' => ['business_name' => ' Alpha Traders ', 'contact_email' => 'hello@alpha.test', 'website' => 'https://alpha.test'],
            'regional' => ['currency' => 'USD', 'timezone' => 'Europe/London'],
        ], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $values = $this->json()['data']['values'];
        $this->assertSame(['Alpha Traders', 'USD', 'Europe/London'], [
            $values['general']['business_name'], $values['regional']['currency'], $values['regional']['timezone'],
        ]);

        $this->call(self::A, 'patch', '/api/v1/admin/settings', [
            'general' => ['contact_email' => 'nope', 'website' => 'ftp://x', 'unknown' => 'x', 'contact_phone' => 'abc'],
            'regional' => ['currency' => 'XYZ', 'timezone' => 'Mars/Base', 'locale' => ''],
            'storefront' => ['status' => 'closed'],
            'secrets' => ['x' => 'y'],
        ], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing([
            'general.contact_email', 'general.website', 'general.unknown', 'general.contact_phone', 'regional.currency',
            'regional.timezone', 'regional.locale', 'storefront.status', 'secrets',
        ], array_keys($this->json()['error']['details']['fields']));
        $this->assertSame('USD', $this->rows(self::A, "SELECT JSON_UNQUOTE(setting_value) v FROM site_settings WHERE setting_key = 'currency'")[0]['v']);

        $event = $this->rows(self::A, "SELECT metadata FROM audit_events WHERE action = 'settings.updated'")[0];
        $changes = json_decode((string)$event['metadata'], true)['changes'];
        $this->assertEquals(['from' => 'INR', 'to' => 'USD'], $changes['regional.currency']);
        $this->assertCount(5, $changes);

        $this->call(self::A, 'get', '/api/v1/admin/settings/history', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->assertSame('settings.updated', $this->json()['data'][0]['action']);
    }

    public function testStorefrontStatusIsPublic(): void
    {
        $this->call(self::A, 'patch', '/api/v1/admin/settings', ['storefront' => ['status' => 'maintenance', 'maintenance_message' => 'Back at 6 pm']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/tenant');
        $this->assertSame(['status' => 'maintenance', 'maintenance_message' => 'Back at 6 pm'], $this->json()['data']['storefront']);
        $this->call(self::B, 'get', '/api/v1/tenant');
        $this->assertSame(['status' => 'open', 'maintenance_message' => null], $this->json()['data']['storefront']);
        // The admin keeps working in maintenance mode.
        $this->call(self::A, 'get', '/api/v1/admin/auth/me', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
    }

    public function testAddressesKeepExactlyOnePrimary(): void
    {
        $base = ['type' => 'warehouse', 'line1' => '1 Road', 'city' => 'Pune', 'country_code' => 'in'];
        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', $base + ['label' => 'First'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $first = $this->json()['data'];
        $this->assertSame([true, 'IN'], [$first['is_primary'], $first['country_code']]);
        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', $base + ['label' => 'Second', 'is_primary' => true], ['STAFFSESSID' => $this->owner]);
        $second = $this->json()['data'];
        $this->assertSame(1, $this->countRows(self::A, 'SELECT COUNT(*) FROM business_addresses WHERE is_primary = 1'));

        $this->call(self::A, 'patch', "/api/v1/admin/settings/addresses/{$second['id']}", ['is_primary' => false], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->call(self::A, 'delete', "/api/v1/admin/settings/addresses/{$second['id']}", [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $this->call(self::A, 'get', '/api/v1/admin/settings/addresses', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame([['First', true]], array_map(fn($a) => [$a['label'], $a['is_primary']], $this->json()['data']));

        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', ['label' => '', 'type' => 'castle', 'country_code' => 'XX'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing(['label', 'type', 'line1', 'city', 'country_code'], array_keys($this->json()['error']['details']['fields']));
        $this->call(self::A, 'patch', '/api/v1/admin/settings/addresses/999999', ['label' => 'x'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
    }

    public function testPermissions(): void
    {
        $this->createStaff(self::A, 'viewer@alpha.test', 'custom_viewers');
        $this->ensureRole(self::A, 'custom_viewers');
        TestTenants::pdo(self::A)->exec("INSERT INTO role_permissions (role_id, permission) SELECT id, 'settings.view' FROM roles WHERE code = 'custom_viewers'");
        $this->createStaff(self::A, 'nobody@alpha.test', 'custom_nobody');
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $nobody = $this->loginStaff(self::A, 'nobody@alpha.test');

        $this->call(self::A, 'get', '/api/v1/admin/settings', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(200);
        foreach (
            [
                ['patch', '/api/v1/admin/settings', ['general' => ['business_name' => 'x']]],
                ['post', '/api/v1/admin/settings/addresses', ['label' => 'x']],
                ['get', '/api/v1/admin/integrations', []],
                ['put', '/api/v1/admin/integrations/smtp', []],
            ] as [$method, $path, $body]
        ) {
            $this->call(self::A, $method, $path, $body, ['STAFFSESSID' => $viewer]);
            $this->assertResponseCode(403, "viewer {$method} {$path}");
        }
        foreach (['/api/v1/admin/settings', '/api/v1/admin/settings/history', '/api/v1/admin/settings/addresses'] as $path) {
            $this->call(self::A, 'get', $path, [], ['STAFFSESSID' => $nobody]);
            $this->assertResponseCode(403, "nobody {$path}");
        }
        // The dashboard is for everyone, but shows only what the admin may see.
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $nobody]);
        $this->assertResponseCode(200);
        $this->assertSame([], $this->json()['data']['checklist']);
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $viewer]);
        $this->assertSame(['profile', 'address'], array_column($this->json()['data']['checklist'], 'key'));
    }

    public function testDashboardChecklistForTheOwner(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(200);
        $data = $this->json()['data'];
        $this->assertSame(['profile', 'address', 'email', 'design', 'home_page', 'menu', 'role', 'staff'], array_column($data['checklist'], 'key'));
        $this->assertSame([false, false, false, false, false, false, false, false], array_column($data['checklist'], 'done'));
        $this->assertSame(['open', 'INR'], [$data['store']['storefront_status'], $data['store']['currency']]);

        $this->call(self::A, 'patch', '/api/v1/admin/settings', ['general' => ['business_name' => 'Alpha', 'contact_email' => 'a@alpha.test']], ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $this->owner]);
        $this->assertTrue($this->json()['data']['checklist'][0]['done']);
        $this->assertSame('Alpha', $this->json()['data']['store']['name']);
    }

    public function testStoresDoNotSeeEachOthersSettings(): void
    {
        $this->call(self::A, 'patch', '/api/v1/admin/settings', ['general' => ['business_name' => 'Alpha only']], ['STAFFSESSID' => $this->owner]);
        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', ['label' => 'A', 'type' => 'other', 'line1' => 'x', 'city' => 'y', 'country_code' => 'IN'], ['STAFFSESSID' => $this->owner]);
        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(self::B, 'owner@beta.test');
        $this->call(self::B, 'get', '/api/v1/admin/settings', [], ['STAFFSESSID' => $beta]);
        $this->assertSame('', $this->json()['data']['values']['general']['business_name']);
        $this->call(self::B, 'get', '/api/v1/admin/settings/addresses', [], ['STAFFSESSID' => $beta]);
        $this->assertSame([], $this->json()['data']);
        // Alpha's session means nothing on beta.
        $this->call(self::B, 'get', '/api/v1/admin/settings', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(401);
    }
}
