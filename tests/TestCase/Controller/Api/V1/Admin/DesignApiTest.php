<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Api\V1\Admin;

use App\Test\TestSuite\AuthTestCase;
use App\Test\TestSuite\TestTenants;
use Cake\Core\Configure;

/**
 * Storefront design API (Phase 05): draft → publish → history → rollback, custom themes,
 * validation, concurrency, permissions and store isolation.
 */
class DesignApiTest extends AuthTestCase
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

    protected function tearDown(): void
    {
        Configure::delete('Storefront.designPaths');
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data Body.
     * @return array<string, mixed>
     */
    private function saveDraft(array $data, ?string $session = null): array
    {
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $session ?? $this->owner]);
        $revision = $this->json()['data']['revision'];
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', $data + ['revision' => $revision], ['STAFFSESSID' => $session ?? $this->owner]);

        return $this->json();
    }

    /**
     * @return array<string, mixed>
     */
    private function publish(?string $note = null): array
    {
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $revision = $this->json()['data']['revision'];
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => $revision, 'note' => $note], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);

        return $this->json()['data'];
    }

    public function testLibraryListsLayoutsThemesAndDefaults(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $data = $this->json()['data'];
        $this->assertSame(['classic', 'minimal'], array_column($data['layouts'], 'code'));
        $this->assertCount(4, $data['themes']);
        $this->assertNotEmpty($data['layouts'][0]['features']);
        $this->assertNotEmpty($data['layouts'][0]['settings']['hero']['fields']);
        $this->assertSame([], $data['store_themes']);
        $this->assertNull($data['live']['version']);
        $this->assertSame('classic', $data['live']['layout_code']);
        $this->assertSame(['source' => 'platform', 'ref' => 'daylight', 'name' => 'Daylight'], $data['live']['theme']);
        $this->assertSame(0, $data['draft']['revision']);
        $this->assertFalse($data['draft']['has_changes']);
        $this->assertArrayHasKey('system', $data['fonts']);
    }

    public function testDraftPublishHistoryAndRollback(): void
    {
        $saved = $this->saveDraft([
            'layout_code' => 'minimal',
            'theme' => ['source' => 'platform', 'ref' => 'midnight'],
            'layout_settings' => ['hero' => ['heading' => 'Hello Alpha']],
        ]);
        $this->assertResponseOk();
        $draft = $saved['data'];
        $this->assertSame(1, $draft['revision']);
        $this->assertSame('minimal', $draft['layout_code']);
        $this->assertSame('Midnight', $draft['theme']['name']);
        $this->assertSame('#0b1120', $draft['tokens']['background']);
        $this->assertSame('Hello Alpha', $draft['layout_settings']['hero']['heading']);
        $this->assertTrue($draft['has_changes']);

        // Nothing is live yet.
        $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $this->owner]);
        $this->assertNull($this->json()['data']['live']['version']);

        $v1 = $this->publish('First look');
        $this->assertSame(1, $v1['version']);
        $this->assertSame('minimal', $v1['layout_code']);
        $this->assertSame('Midnight', $v1['theme']['name']);
        $this->assertSame('publish', $v1['source']);

        // Change colors only: the draft is "customised", the live version keeps its snapshot.
        $draft = $this->saveDraft(['tokens' => ['primary' => '#ff6600']])['data'];
        $this->assertSame('Midnight (customised)', $draft['theme']['name']);
        $v2 = $this->publish();
        $this->assertSame(2, $v2['version']);
        $this->assertSame('#ff6600', $v2['tokens']['primary']);

        $this->call(self::A, 'get', '/api/v1/admin/design/history', [], ['STAFFSESSID' => $this->owner]);
        $history = $this->json();
        $this->assertSame([2, 1], array_column($history['data'], 'version'));
        $this->assertSame([true, false], array_column($history['data'], 'live'));
        $this->assertSame('Owner', $history['data'][0]['published_by_name']);
        $this->assertSame(2, $history['meta']['pagination']['total']);

        $this->call(self::A, 'post', '/api/v1/admin/design/history/1/rollback', ['note' => 'Back to v1'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $v3 = $this->json()['data'];
        $this->assertSame(3, $v3['version']);
        $this->assertSame('rollback', $v3['source']);
        $this->assertSame(1, $v3['rolled_back_from']);
        $this->assertSame('#38bdf8', $v3['tokens']['primary']);

        $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame(3, $this->json()['data']['live']['version']);

        $actions = array_column($this->rows(self::A, 'SELECT action FROM audit_events ORDER BY id'), 'action');
        $this->assertContains('design.draft_saved', $actions);
        $this->assertContains('design.published', $actions);
        $this->assertContains('design.rolled_back', $actions);

        $this->call(self::A, 'post', '/api/v1/admin/design/history/99/rollback', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(404);
    }

    public function testSwitchingLayoutsKeepsEachLayoutsSettings(): void
    {
        $this->saveDraft(['layout_settings' => ['hero' => ['heading' => 'Classic heading']]]);
        $this->saveDraft(['layout_code' => 'minimal', 'layout_settings' => ['hero' => ['heading' => 'Minimal heading']]]);
        $draft = $this->saveDraft(['layout_code' => 'classic'])['data'];
        $this->assertSame('Classic heading', $draft['layout_settings']['hero']['heading']);
        $draft = $this->saveDraft(['layout_code' => 'minimal'])['data'];
        $this->assertSame('Minimal heading', $draft['layout_settings']['hero']['heading']);
    }

    public function testInvalidChangesAreRejected(): void
    {
        $body = $this->saveDraft([
            'layout_code' => 'brutalist',
            'theme' => ['source' => 'platform', 'ref' => 'neon'],
            'tokens' => ['primary' => 'red;}body{display:none', 'evil' => '#000000'],
            'layout_settings' => ['hero' => ['button_link' => 'javascript:alert(1)', 'nope' => 1]],
        ]);
        $this->assertResponseCode(422);
        $fields = array_keys($body['error']['details']['fields']);
        $this->assertContains('layout_code', $fields);
        $this->assertContains('theme', $fields);
        $this->assertContains('tokens.primary', $fields);
        $this->assertContains('tokens.evil', $fields);
        $this->assertContains('layout_settings.hero.button_link', $fields);
        $this->assertContains('layout_settings.hero.nope', $fields);
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM design_drafts'));

        $this->call(self::A, 'put', '/api/v1/admin/design/draft', ['layout_code' => 'minimal'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertArrayHasKey('revision', $this->json()['error']['details']['fields']);
    }

    public function testStaleRevisionsAreRefused(): void
    {
        $this->saveDraft(['layout_code' => 'minimal']);
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', ['revision' => 0, 'layout_code' => 'classic'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame('CONFLICT', $this->errorCode());
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => 0], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->assertSame(0, $this->countRows(self::A, 'SELECT COUNT(*) FROM design_publications'));
    }

    public function testDiscardResetsTheDraftToTheLiveDesign(): void
    {
        $this->saveDraft(['layout_code' => 'minimal']);
        $this->publish();
        $this->saveDraft(['layout_code' => 'classic']);
        $this->call(self::A, 'delete', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $draft = $this->json()['data'];
        $this->assertSame('minimal', $draft['layout_code']);
        $this->assertFalse($draft['has_changes']);
    }

    public function testALayoutCanLimitItsThemes(): void
    {
        $root = TMP . 'design-limit-' . bin2hex(random_bytes(4));
        mkdir($root . '/layouts', 0777, true);
        $source = ROOT . '/storefront/layouts/minimal';
        $target = $root . '/layouts/light_only';
        self::copyDir($source . '/templates', $target . '/templates');
        $manifest = json_decode((string)file_get_contents($source . '/layout.json'), true);
        $manifest['code'] = 'light_only';
        $manifest['name'] = 'Light only';
        $manifest['themes'] = ['allow' => ['daylight', 'meadow']];
        file_put_contents($target . '/layout.json', (string)json_encode($manifest));
        Configure::write('Storefront.designPaths', [$root]);
        try {
            $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $this->owner]);
            $layouts = array_column($this->json()['data']['layouts'], null, 'code');
            $this->assertSame(['daylight', 'meadow'], $layouts['light_only']['theme_codes']);

            $body = $this->saveDraft(['layout_code' => 'light_only', 'theme' => ['source' => 'platform', 'ref' => 'midnight']]);
            $this->assertResponseCode(422);
            $this->assertArrayHasKey('theme', $body['error']['details']['fields']);

            // A custom theme based on an allowed theme is accepted; one based on midnight is not.
            $this->call(self::A, 'post', '/api/v1/admin/design/themes', ['name' => 'Night', 'base_theme' => 'midnight'], ['STAFFSESSID' => $this->owner]);
            $night = $this->json()['data']['uuid'];
            $this->saveDraft(['layout_code' => 'light_only', 'theme' => ['source' => 'store', 'ref' => $night]]);
            $this->assertResponseCode(422);
            $this->call(self::A, 'post', '/api/v1/admin/design/themes', ['name' => 'Bright', 'base_theme' => 'daylight'], ['STAFFSESSID' => $this->owner]);
            $bright = $this->json()['data']['uuid'];
            $this->saveDraft(['layout_code' => 'light_only', 'theme' => ['source' => 'store', 'ref' => $bright]]);
            $this->assertResponseOk();
        } finally {
            self::removeDir($root);
        }
    }

    private static function copyDir(string $from, string $to): void
    {
        mkdir($to, 0777, true);
        foreach (scandir($from) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("{$from}/{$item}") ? self::copyDir("{$from}/{$item}", "{$to}/{$item}") : copy("{$from}/{$item}", "{$to}/{$item}");
        }
    }

    private static function removeDir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            is_dir("{$dir}/{$item}") ? self::removeDir("{$dir}/{$item}") : unlink("{$dir}/{$item}");
        }
        rmdir($dir);
    }

    public function testStoreThemes(): void
    {
        $this->call(self::A, 'post', '/api/v1/admin/design/themes', [
            'name' => 'Brand colors',
            'base_theme' => 'terracotta',
            'tokens' => ['primary' => '#0055aa'],
        ], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(201);
        $theme = $this->json()['data'];
        $this->assertSame('store', $theme['source']);
        $this->assertSame('#0055aa', $theme['tokens']['primary']);
        $this->assertSame('#fffbf5', $theme['tokens']['background'], 'missing colors come from the base theme');

        // Duplicate name / invalid tokens / unknown base.
        $this->call(self::A, 'post', '/api/v1/admin/design/themes', ['name' => 'Brand colors', 'base_theme' => 'nope', 'tokens' => ['text' => 'black']], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(422);
        $this->assertEqualsCanonicalizing(['name', 'base_theme', 'tokens.text'], array_keys($this->json()['error']['details']['fields']));

        // The draft uses it, then the theme is edited: the draft follows, the live store does not.
        $this->saveDraft(['theme' => ['source' => 'store', 'ref' => $theme['uuid']]]);
        $this->publish();
        $this->call(self::A, 'patch', '/api/v1/admin/design/themes/' . $theme['uuid'], ['tokens' => ['primary' => '#008800'], 'name' => 'Brand v2'], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        $this->call(self::A, 'get', '/api/v1/admin/design/draft', [], ['STAFFSESSID' => $this->owner]);
        $draft = $this->json()['data'];
        $this->assertSame('#008800', $draft['tokens']['primary']);
        $this->assertSame('Brand v2', $draft['theme']['name']);
        $this->call(self::A, 'get', '/api/v1/admin/design/history', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('#0055aa', $this->json()['data'][0]['tokens']['primary']);

        // Can't delete while the draft uses it.
        $this->call(self::A, 'delete', '/api/v1/admin/design/themes/' . $theme['uuid'], [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(409);
        $this->saveDraft(['theme' => ['source' => 'platform', 'ref' => 'daylight']]);
        $this->call(self::A, 'delete', '/api/v1/admin/design/themes/' . $theme['uuid'], [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseOk();
        // The published version keeps its snapshot even though the theme is gone.
        $this->call(self::A, 'get', '/api/v1/admin/design/history', [], ['STAFFSESSID' => $this->owner]);
        $this->assertSame('#0055aa', $this->json()['data'][0]['tokens']['primary']);
    }

    public function testPermissions(): void
    {
        $this->ensureRole(self::A, 'design_viewer', ['account.self', 'design.view']);
        $this->createStaff(self::A, 'viewer@alpha.test', 'design_viewer');
        $this->ensureRole(self::A, 'design_editor', ['account.self', 'design.view', 'design.manage']);
        $this->createStaff(self::A, 'editor@alpha.test', 'design_editor');
        $this->createStaff(self::A, 'other@alpha.test', 'other_role');

        $viewer = $this->loginStaff(self::A, 'viewer@alpha.test');
        $editor = $this->loginStaff(self::A, 'editor@alpha.test');
        $other = $this->loginStaff(self::A, 'other@alpha.test');

        $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $other]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $viewer]);
        $this->assertResponseOk();
        $this->call(self::A, 'put', '/api/v1/admin/design/draft', ['revision' => 0, 'layout_code' => 'minimal'], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'post', '/api/v1/admin/design/themes', ['name' => 'X', 'base_theme' => 'daylight'], ['STAFFSESSID' => $viewer]);
        $this->assertResponseCode(403);

        $this->saveDraft(['layout_code' => 'minimal'], $editor);
        $this->assertResponseOk();
        $this->call(self::A, 'post', '/api/v1/admin/design/publish', ['revision' => 1], ['STAFFSESSID' => $editor]);
        $this->assertResponseCode(403);
        $this->call(self::A, 'post', '/api/v1/admin/design/history/1/rollback', [], ['STAFFSESSID' => $editor]);
        $this->assertResponseCode(403);

        $this->call(self::A, 'get', '/api/v1/admin/design', []);
        $this->assertResponseCode(401);
    }

    public function testStoresDoNotSeeEachOthersDesign(): void
    {
        $this->saveDraft(['layout_code' => 'minimal', 'theme' => ['source' => 'platform', 'ref' => 'terracotta']]);
        $this->call(self::A, 'post', '/api/v1/admin/design/themes', ['name' => 'Alpha only', 'base_theme' => 'daylight'], ['STAFFSESSID' => $this->owner]);
        $alphaTheme = $this->json()['data']['uuid'];
        $this->publish();

        $this->createStaff(self::B, 'owner@beta.test');
        $beta = $this->loginStaff(self::B, 'owner@beta.test');
        $this->call(self::B, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $beta]);
        $data = $this->json()['data'];
        $this->assertNull($data['live']['version']);
        $this->assertSame([], $data['store_themes']);
        $this->assertSame('classic', $data['live']['layout_code']);
        $this->call(self::B, 'get', '/api/v1/admin/design/history', [], ['STAFFSESSID' => $beta]);
        $this->assertSame([], $this->json()['data']);

        // Beta can't use or edit Alpha's custom theme.
        $this->call(self::B, 'put', '/api/v1/admin/design/draft', ['revision' => 0, 'theme' => ['source' => 'store', 'ref' => $alphaTheme]], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(422);
        $this->call(self::B, 'patch', '/api/v1/admin/design/themes/' . $alphaTheme, ['name' => 'Mine'], ['STAFFSESSID' => $beta]);
        $this->assertResponseCode(404);

        // Alpha's session means nothing on Beta.
        $this->call(self::B, 'get', '/api/v1/admin/design', [], ['STAFFSESSID' => $this->owner]);
        $this->assertResponseCode(401);
    }

    public function testDesignChangesAppearInSettingsHistoryAndDashboard(): void
    {
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $this->owner]);
        $checklist = array_column($this->json()['data']['checklist'], 'done', 'key');
        $this->assertFalse($checklist['design']);
        $this->saveDraft(['layout_code' => 'minimal']);
        $this->publish();
        $this->call(self::A, 'get', '/api/v1/admin/dashboard', [], ['STAFFSESSID' => $this->owner]);
        $this->assertTrue(array_column($this->json()['data']['checklist'], 'done', 'key')['design']);
        $this->call(self::A, 'get', '/api/v1/admin/settings/history', [], ['STAFFSESSID' => $this->owner]);
        $this->assertContains('design.published', array_column($this->json()['data'], 'action'));
    }
}
