<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\CmsTestTrait;
use App\Test\TestSuite\TestTenants;

/**
 * Manual redirects (Phase 06, P6-D8): store paths to store paths or https addresses, 301/302,
 * no loops or chains, reserved paths protected.
 */
class RedirectsApiTest extends AuthTestCase
{
    use CmsTestTrait;

    private const A = TestTenants::ALPHA;

    private string $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStaff(self::A, 'owner@alpha.test');
        $this->owner = $this->loginStaff(self::A, 'owner@alpha.test');
    }

    public function testRedirectsAnswerOnTheStorefront(): void
    {
        $this->call(self::A, 'post', '/api/v1/admin/redirects', ['from_path' => '/old-catalogue', 'to_path' => '/pages/catalogue', 'status_code' => 301], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $id = $this->json()['data']['id'];
        $this->call(self::A, 'post', '/api/v1/admin/redirects', ['from_path' => '/summer', 'to_path' => 'https://campaign.example.com/summer', 'status_code' => 302], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);

        $this->html(self::A, '/old-catalogue');
        $this->assertResponseCode(301);
        $this->assertHeader('Location', '/pages/catalogue');
        $this->html(self::A, '/summer/');
        $this->assertResponseCode(302);
        $this->assertHeader('Location', 'https://campaign.example.com/summer');
        $this->html(self::A, '/nothing-here');
        $this->assertResponseCode(404);

        $this->call(self::A, 'patch', '/api/v1/admin/redirects/' . $id, ['to_path' => '/pages/new-catalogue'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->html(self::A, '/old-catalogue');
        $this->assertHeader('Location', '/pages/new-catalogue');
        $this->call(self::A, 'delete', '/api/v1/admin/redirects/' . $id, [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->html(self::A, '/old-catalogue');
        $this->assertResponseCode(404);
    }

    public function testLoopsChainsAndReservedPathsAreRefused(): void
    {
        $this->call(self::A, 'post', '/api/v1/admin/redirects', ['from_path' => '/a', 'to_path' => '/b'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $cases = [
            ['from_path' => '/c', 'to_path' => '/a'],
            ['from_path' => '/b', 'to_path' => '/c'],
            ['from_path' => '/a', 'to_path' => '/d'],
            ['from_path' => '/x', 'to_path' => '/x'],
            ['from_path' => '/admin/settings', 'to_path' => '/'],
            ['from_path' => '/api/v1/admin/pages', 'to_path' => '/'],
            ['from_path' => '/', 'to_path' => '/pages/home'],
            ['from_path' => 'no-slash', 'to_path' => '/'],
            ['from_path' => '/y', 'to_path' => 'javascript:alert(1)'],
            ['from_path' => '/y', 'to_path' => 'http://insecure.example'],
            ['from_path' => '/y', 'to_path' => '/z', 'status_code' => 307],
        ];
        foreach ($cases as $i => $case) {
            $this->call(self::A, 'post', '/api/v1/admin/redirects', $case, ['STAFFSESSID' => $this->owner]);
            $this->assertResponseCode(422, "case {$i}");
        }
    }

    public function testAPublishedPageTakesOverItsPath(): void
    {
        $this->call(self::A, 'post', '/api/v1/admin/redirects', ['from_path' => '/pages/faq', 'to_path' => '/pages/help'], ['STAFFSESSID' => $this->owner]);
        $uuid = $this->createPage(self::A, $this->owner, 'FAQ')['uuid'];
        $this->publishPage(self::A, $this->owner, $uuid);
        $this->html(self::A, '/pages/faq');
        $this->assertResponseOk();
        $this->assertSame(0, $this->countRows(self::A, "SELECT COUNT(*) FROM redirects WHERE from_path = '/pages/faq'"));
    }

    public function testPermissions(): void
    {
        $this->ensureRole(self::A, 'viewer', ['account.self', 'pages.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'viewer');
        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $this->call(self::A, 'get', '/api/v1/admin/redirects', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();
        $this->call(self::A, 'post', '/api/v1/admin/redirects', ['from_path' => '/a', 'to_path' => '/b'], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);
    }
}
