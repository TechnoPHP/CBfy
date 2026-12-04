<?php
declare(strict_types=1);

namespace App\Test\TestCase\Settings;

use App\Auth\Permission;
use App\Error\ApiException;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\SmtpTester;
use App\Settings\SettingsCatalog;
use Cake\Network\Exception\SocketException;
use Cake\TestSuite\TestCase;
use RuntimeException;

/**
 * Settings / integration catalogs and SMTP helpers (Phase 04).
 */
class CatalogsTest extends TestCase
{
    public function testDefaultsAndOptionLists(): void
    {
        $regional = SettingsCatalog::definitions()['regional'];
        $this->assertSame(['en_IN', 'Asia/Kolkata', 'INR'], [
            $regional['locale']['default'], $regional['timezone']['default'], $regional['currency']['default'],
        ]);
        $currencies = SettingsCatalog::options('currencies');
        $this->assertArrayHasKey('INR', $currencies);
        $this->assertArrayHasKey('USD', $currencies);
        $this->assertArrayNotHasKey('DEM', $currencies, 'historical currencies are left out');
        $this->assertSame('India', SettingsCatalog::options('countries')['IN']);
        $this->assertArrayHasKey('Asia/Kolkata', SettingsCatalog::options('timezones'));
        $this->assertSame('English (India)', SettingsCatalog::options('locales')['en_IN']);
    }

    public function testNewPermissionsAreGrantable(): void
    {
        foreach ([Permission::SETTINGS_VIEW, Permission::SETTINGS_MANAGE, Permission::INTEGRATIONS_VIEW, Permission::INTEGRATIONS_MANAGE] as $p) {
            $this->assertContains($p, Permission::all());
            $this->assertFalse(Permission::isReserved($p), $p);
        }
    }

    public function testIntegrationValidation(): void
    {
        $settings = IntegrationCatalog::validateSettings('smtp', ['host' => 'SMTP.Example.com', 'port' => '465'], []);
        $this->assertSame(['smtp.example.com', 465, 'starttls'], [$settings['host'], $settings['port'], $settings['encryption']]);
        $this->assertSame(['host', 'from_name', 'from_email'], IntegrationCatalog::missing('smtp', IntegrationCatalog::validateSettings('smtp', [], []), []));

        foreach (
            [
                ['smtp', ['host' => 'bad host!']], ['smtp', ['port' => 70000]], ['smtp', ['encryption' => 'xyz']],
                ['smtp', ['from_email' => 'nope']], ['smtp', ['unknown' => 'x']],
                ['storage', ['max_upload_mb' => 51]], ['storage', ['allowed_types' => ['svg']]], ['storage', ['allowed_types' => []]],
                ['google_maps', ['browser_key' => 'not-a-key']], ['google_analytics', ['measurement_id' => 'UA-123']],
                ['google_analytics', ['tag_manager_id' => 'GTM']], ['google_maps', ['storefront_map' => 'yes']],
            ] as [$code, $input]
        ) {
            try {
                IntegrationCatalog::validateSettings($code, $input, []);
                $this->fail($code . ' accepted ' . json_encode($input));
            } catch (ApiException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
        $ok = IntegrationCatalog::validateSettings('google_analytics', ['measurement_id' => 'G-ABC123XYZ', 'tag_manager_id' => 'GTM-AB12CD'], []);
        $this->assertTrue($ok['require_consent'], 'consent required by default');
    }

    public function testSecretsAreWriteOnlyAndKnownOnly(): void
    {
        $this->assertSame(['password' => 'x'], IntegrationCatalog::validateSecrets('smtp', ['password' => 'x']));
        $this->assertSame([], IntegrationCatalog::validateSecrets('smtp', ['password' => '']), 'empty = keep');
        $this->expectException(ApiException::class);
        IntegrationCatalog::validateSecrets('smtp', ['api_key' => 'x']);
    }

    public function testExtensibleWithoutSchemaChanges(): void
    {
        IntegrationCatalog::register('crm_test', [
            'label' => 'CRM', 'description' => 'x', 'testable' => false,
            'fields' => ['account' => ['type' => 'string', 'label' => 'Account', 'default' => '', 'required' => true]],
            'secrets' => ['api_key' => ['label' => 'API key', 'required' => true]],
        ]);
        try {
            $this->assertArrayHasKey('crm_test', IntegrationCatalog::definitions());
            $this->assertSame(['account', 'api_key'], IntegrationCatalog::missing('crm_test', ['account' => ''], []));
        } finally {
            IntegrationCatalog::resetExtra();
        }
    }

    public function testSmtpTransportConfigAndSafeMessages(): void
    {
        $tls = SmtpTester::transportConfig(['host' => 'mail.x', 'port' => 465, 'encryption' => 'tls', 'username' => 'u'], ['password' => 'p']);
        $this->assertSame(['ssl://mail.x', false, 'u', 'p'], [$tls['host'], $tls['tls'], $tls['username'], $tls['password']]);
        $start = SmtpTester::transportConfig(['host' => 'mail.x', 'port' => 587, 'encryption' => 'starttls', 'username' => ''], ['password' => 'p']);
        $this->assertSame(['mail.x', true, null, null], [$start['host'], $start['tls'], $start['username'], $start['password']]);

        $this->assertStringContainsString('Could not connect to mail.x:25', SmtpTester::describe(new SocketException('Unable to connect to SMTP server.'), 'mail.x', 25));
        $this->assertStringContainsString('refused the sign-in', SmtpTester::describe(new SocketException('SMTP server did not accept the password.'), 'mail.x', 25));
        $this->assertSame('The mail server rejected the connection.', SmtpTester::describe(new RuntimeException('535 5.7.8 user=secret-user'), 'mail.x', 25));
    }

    public function testEveryIntegrationPatternIsAValidRegex(): void
    {
        foreach (IntegrationCatalog::definitions() as $code => $definition) {
            foreach ($definition['fields'] as $name => $field) {
                if (isset($field['pattern'])) {
                    set_error_handler(fn(): bool => true);
                    try {
                        $result = preg_match((string)$field['pattern'], '');
                    } finally {
                        restore_error_handler();
                    }
                    $this->assertNotFalse($result, "{$code}.{$name}");
                }
            }
        }
    }

    public function testMediaStorageFieldsValidateStoreValues(): void
    {
        $settings = IntegrationCatalog::validateSettings('storage', [
            'bucket' => 'my-store.media',
            'region' => 'ap-south-1',
            'folder' => '/a/b/',
            'cdn_url' => 'https://cdn.example.com/img',
        ], []);
        $this->assertSame(['my-store.media', 'ap-south-1', 'a/b', 'https://cdn.example.com/img'], [
            $settings['bucket'], $settings['region'], $settings['folder'], $settings['cdn_url'],
        ]);
        $this->assertSame('uuid-1', IntegrationCatalog::storeDefaults('storage', ['folder' => null], 'uuid-1')['folder']);
        $this->assertSame('', IntegrationCatalog::storeDefaults('storage', ['folder' => ''], 'uuid-1')['folder']);
        foreach (['bucket' => 'xn--bad', 'region' => 'south-1', 'folder' => 'a/../b', 'cdn_url' => 'https://x.test/<script>'] as $field => $value) {
            try {
                IntegrationCatalog::validateSettings('storage', [$field => $value], []);
                $this->fail("{$field} accepted {$value}");
            } catch (ApiException $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
    }
}
