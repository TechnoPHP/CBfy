<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Storefront;

use App\Storefront\OpeningHours;
use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use DateTimeImmutable;

/**
 * Store locations (Phase 05 Addendum A, P5-D10): configured by the store admin; the storefront
 * footer shows the chosen ones and "Our stores" lists the locator locations with opening hours.
 */
class LocationsTest extends AuthTestCase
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

    /**
     * @param array<string, mixed> $extra Fields.
     * @return array<string, mixed>
     */
    private function addLocation(array $extra = []): array
    {
        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', $extra + [
            'label' => 'Head office', 'type' => 'registered', 'line1' => '1 MG Road', 'city' => 'Pune', 'country_code' => 'IN',
        ], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);

        return $this->json()['data'];
    }

    private function page(string $store, string $path): string
    {
        $this->_request = [];
        $this->_cookie = [];
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('http://' . $this->stores[$store]['host'] . $path);

        return (string)$this->_response->getBody();
    }

    private static function weekdays(string $open = '09:00', string $close = '18:00'): array
    {
        $day = ['open' => $open, 'close' => $close];

        return ['days' => ['mon' => $day, 'tue' => $day, 'wed' => $day, 'thu' => $day, 'fri' => $day, 'sat' => null, 'sun' => null], 'note' => 'Closed on public holidays'];
    }

    public function testLocationFieldsAndValidation(): void
    {
        $first = $this->addLocation();
        $this->assertTrue($first['is_primary']);
        $this->assertTrue($first['show_in_footer'], 'the primary location is in the footer by default');
        $this->assertTrue($first['is_active']);
        $this->assertFalse($first['show_in_locator']);

        $shop = $this->addLocation([
            'label' => 'Koregaon Park shop', 'type' => 'store', 'email' => 'kp@alpha.test', 'phone' => '+91 20 1234 5678',
            'latitude' => '18.536200', 'longitude' => 73.893900, 'opening_hours' => self::weekdays(),
            'show_in_locator' => true, 'pickup_available' => true,
        ]);
        $this->assertSame(18.5362, $shop['latitude']);
        $this->assertFalse($shop['show_in_footer']);
        $this->assertSame(['open' => '09:00', 'close' => '18:00'], $shop['opening_hours']['days']['mon']);
        $this->assertNull($shop['opening_hours']['days']['sun']);

        $this->call(self::A, 'post', '/api/v1/admin/settings/addresses', [
            'label' => 'Bad', 'type' => 'castle', 'line1' => 'x', 'city' => 'y', 'country_code' => 'IN',
            'email' => 'nope', 'latitude' => 95, 'longitude' => 10,
            'opening_hours' => ['days' => ['mon' => ['open' => '18:00', 'close' => '09:00'], 'tue' => ['open' => '9am', 'close' => '5pm'], 'funday' => null], 'note' => "x\ny"],
            'show_in_footer' => 'yes',
        ], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing(
            ['type', 'email', 'latitude', 'opening_hours.mon', 'opening_hours.tue', 'opening_hours', 'opening_hours.note', 'show_in_footer'],
            array_keys($this->json()['error']['details']['fields']),
        );

        // The primary location must stay active.
        $this->call(self::A, 'patch', '/api/v1/admin/settings/addresses/' . $first['id'], ['is_active' => false], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertArrayHasKey('is_active', $this->json()['error']['details']['fields']);

        // Clearing the pin and the hours.
        $this->call(self::A, 'patch', '/api/v1/admin/settings/addresses/' . $shop['id'], ['latitude' => '', 'longitude' => '', 'opening_hours' => null], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->assertNull($this->json()['data']['latitude']);
        $this->assertNull($this->json()['data']['opening_hours']);
    }

    public function testFooterShowsTheChosenActiveLocations(): void
    {
        $this->addLocation();
        $warehouse = $this->addLocation(['label' => 'Chakan warehouse', 'type' => 'warehouse', 'line1' => 'Plot 7 MIDC', 'show_in_footer' => true]);
        $hidden = $this->addLocation(['label' => 'Old shop', 'type' => 'store', 'line1' => '9 Old Street', 'show_in_footer' => true]);
        $this->call(self::A, 'patch', '/api/v1/admin/settings/addresses/' . $hidden['id'], ['is_active' => false], ['STAFFSESSID' => $this->owner]);

        $html = $this->page(self::A, '/');
        $this->assertStringContainsString('1 MG Road', $html);
        $this->assertStringContainsString('Plot 7 MIDC', $html);
        $this->assertStringContainsString('Chakan warehouse', $html, 'labels shown when several');
        $this->assertStringNotContainsString('9 Old Street', $html, 'inactive locations are hidden');

        $this->call(self::A, 'patch', '/api/v1/admin/settings/addresses/' . $warehouse['id'], ['show_in_footer' => false], ['STAFFSESSID' => $this->owner]);
        $this->assertStringNotContainsString('Plot 7 MIDC', $this->page(self::A, '/'));
    }

    public function testOurStoresPage(): void
    {
        // No locator locations: no page and no menu link.
        $this->addLocation();
        $this->page(self::A, '/stores');
        $this->assertResponseCode(404);
        $this->assertStringNotContainsString('Our stores', $this->page(self::A, '/'));

        $this->addLocation([
            'label' => 'Koregaon Park shop', 'type' => 'store', 'line1' => 'Lane 5', 'phone' => '+91 20 1234 5678',
            'latitude' => 18.5362, 'longitude' => 73.8939, 'opening_hours' => self::weekdays(),
            'show_in_locator' => true, 'pickup_available' => true,
        ]);
        $this->assertStringContainsString('href="/stores"', $this->page(self::A, '/'));

        $html = $this->page(self::A, '/stores');
        $this->assertResponseOk();
        $this->assertStringContainsString('Koregaon Park shop', $html);
        $this->assertStringContainsString('Lane 5', $html);
        $this->assertStringContainsString('Order online and collect here.', $html);
        $this->assertStringContainsString('Closed on public holidays', $html);
        $this->assertMatchesRegularExpression('/(Open now|Closed now)/', $html);
        $this->assertStringContainsString('https://www.google.com/maps/dir/?api=1&amp;destination=18.5362%2C73.8939', $html);
        $this->assertStringNotContainsString('maps/embed', $html, 'no map without the Google Maps integration');
        $this->assertHeaderContains('Content-Security-Policy', "frame-src 'none'");

        // With Google Maps enabled: an embedded map, and the CSP allows Google's frame.
        $key = 'AIza' . str_repeat('C', 35);
        $this->call(self::A, 'put', '/api/v1/admin/integrations/google_maps', ['enabled' => true, 'settings' => ['browser_key' => $key]], ['STAFFSESSID' => $this->owner]);
        $html = $this->page(self::A, '/stores');
        $this->assertStringContainsString('https://www.google.com/maps/embed/v1/place?key=' . $key, $html);
        $this->assertHeaderContains('Content-Security-Policy', 'frame-src https://www.google.com');

        // Another store has none of it.
        $this->page(self::B, '/stores');
        $this->assertResponseCode(404);
    }

    public function testOpenNowUsesTheStoresTimeZone(): void
    {
        $hours = self::weekdays('09:00', '18:00');
        // Monday 2026-12-07 04:00 UTC = 09:30 in Asia/Kolkata (UTC+5:30): open there, closed in London.
        $now = new DateTimeImmutable('2026-12-07T04:00:00Z');
        $this->assertTrue(OpeningHours::status($hours, 'Asia/Kolkata', $now)['open_now']);
        $this->assertFalse(OpeningHours::status($hours, 'Europe/London', $now)['open_now']);
        // Sunday is closed.
        $this->assertFalse(OpeningHours::status($hours, 'Asia/Kolkata', new DateTimeImmutable('2026-12-06T06:00:00Z'))['open_now']);
        $status = OpeningHours::status(null, 'Asia/Kolkata', $now);
        $this->assertNull($status['open_now']);
        $this->assertSame('mon', $status['today']);
        $this->assertCount(7, $status['week']);
    }
}
