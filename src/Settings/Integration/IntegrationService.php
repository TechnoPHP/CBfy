<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\RateLimiter;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Settings\Secret\EncryptedSecretStore;
use App\Settings\Secret\SecretStore;
use App\Settings\Secret\SecretStoreException;
use App\Tenancy\TenantContextHolder;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use SensitiveParameter;

/**
 * Store integrations (Phase 04, brief §5–6): read safe status, save non-secret settings and
 * write-only secrets, remove credentials, run rate-limited connection tests.
 *
 * Secrets are sealed by the SecretStore (P4-D1), never returned (responses only say which ones
 * are set), never logged or audited (audit summaries list changed field NAMES for secrets).
 * Changing a setting or secret of a testable integration clears its last test, so e.g. store
 * email is not used again until the new configuration passed a test (P4-D5).
 */
final class IntegrationService
{
    /**
     * @param \App\Settings\Secret\SecretStore $secrets Secret store.
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param \App\Auth\RateLimiter $limiter Limiter.
     * @param \App\Settings\Integration\SmtpTester $smtpTester SMTP tester.
     * @param \App\Settings\Integration\StorageTester $storageTester Storage tester.
     */
    public function __construct(
        private readonly SecretStore $secrets,
        private readonly AuditLogger $audit,
        private readonly RateLimiter $limiter,
        private readonly SmtpTester $smtpTester,
        private readonly StorageTester $storageTester,
    ) {
    }

    /**
     * Built from configuration (CLI commands and mail sending outside the DI container).
     *
     * @return self
     */
    public static function default(): self
    {
        return new self(
            EncryptedSecretStore::fromConfig(),
            new AuditLogger(),
            new RateLimiter('rate_limit'),
            new SmtpTester(),
            new StorageTester(),
        );
    }

    /**
     * @return list<array<string, mixed>> Every catalog integration with its safe status.
     */
    public function list(): array
    {
        $out = [];
        foreach (array_keys(IntegrationCatalog::definitions()) as $code) {
            $out[] = $this->get($code);
        }

        return $out;
    }

    /**
     * @param string $code Integration code.
     * @return array<string, mixed> Safe representation (never secret values).
     */
    public function get(string $code): array
    {
        $definition = IntegrationCatalog::get($code);
        $row = $this->row($code);
        $settings = IntegrationCatalog::storeDefaults(
            $code,
            IntegrationCatalog::validateSettings($code, [], $row !== null ? (array)$row->get('settings') : []),
            TenantContextHolder::require()->uuid,
        );
        $secretFields = $row !== null ? array_values((array)$row->get('secret_fields')) : [];
        $secrets = [];
        foreach ($definition['secrets'] as $name => $secret) {
            $secrets[$name] = ['label' => $secret['label'], 'configured' => in_array($name, $secretFields, true)];
        }
        $fields = [];
        foreach ($definition['fields'] as $name => $field) {
            $fields[$name] = array_intersect_key($field, array_flip([
                'type',
                'label',
                'required',
                'options',
                'min',
                'max',
            ]));
        }

        return [
            'code' => $code,
            'label' => $definition['label'],
            'description' => $definition['description'],
            'testable' => $definition['testable'],
            'enabled' => $row !== null && (bool)$row->get('enabled'),
            'status' => $row !== null ? (string)$row->get('status') : 'not_configured',
            'environment' => self::environment(),
            'settings' => $settings,
            'fields' => $fields,
            'secrets' => $secrets,
            'read_only' => IntegrationCatalog::readOnly($code, TenantContextHolder::require()->uuid),
            'missing' => IntegrationCatalog::missing($code, $settings, $secretFields),
            'last_test' => $row !== null && $row->get('last_tested_at') !== null
                ? [
                    'at' => $row->get('last_tested_at') instanceof DateTime
                        ? $row->get('last_tested_at')->toIso8601String()
                        : null,
                    'status' => $row->get('last_test_status'),
                    'message' => $row->get('last_test_message'),
                ]
                : null,
        ];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $code Integration code.
     * @param array<string, mixed> $input `enabled?`, `settings?`, `secrets?` (write-only; empty = keep)
     * @return array<string, mixed>
     */
    public function save(Actor $actor, string $code, #[SensitiveParameter] array $input): array
    {
        IntegrationCatalog::get($code);
        $tenant = TenantContextHolder::require()->uuid;
        $row = $this->row($code);
        $currentSettings = $row !== null ? (array)$row->get('settings') : [];
        $settingsInput = $input['settings'] ?? [];
        if (!is_array($settingsInput)) {
            throw ApiException::validation(['settings' => ['Must be an object.']]);
        }
        $settings = IntegrationCatalog::storeDefaults(
            $code,
            IntegrationCatalog::validateSettings($code, $settingsInput, $currentSettings),
            $tenant,
        );
        $newSecrets = IntegrationCatalog::validateSecrets($code, $input['secrets'] ?? null);
        $enabled = array_key_exists('enabled', $input)
            ? $input['enabled']
            : ($row !== null && (bool)$row->get('enabled'));
        if (!is_bool($enabled)) {
            throw ApiException::validation(['enabled' => ['Must be true or false.']]);
        }

        $stored = $this->storedSecrets($row, $tenant, $code);
        $allSecrets = $newSecrets + $stored;
        $secretFields = array_keys($allSecrets);
        sort($secretFields);
        $missing = IntegrationCatalog::missing($code, $settings, $secretFields);
        if ($enabled && $missing !== []) {
            throw ApiException::validation(['enabled' => [
                'Fill in the required fields before enabling: ' . implode(', ', $missing) . '.',
            ]]);
        }

        $changedSettings = [];
        $before = IntegrationCatalog::storeDefaults(
            $code,
            IntegrationCatalog::validateSettings($code, [], $currentSettings),
            $tenant,
        );
        foreach ($settings as $name => $value) {
            if (($before[$name] ?? null) !== $value) {
                $changedSettings[$name] = ['from' => $before[$name] ?? null, 'to' => $value];
            }
        }
        $wasEnabled = $row !== null && (bool)$row->get('enabled');

        $table = self::table();
        $row ??= $table->newEntity(['integration_code' => $code], ['accessibleFields' => ['*' => true]]);
        $row->set('settings', $settings);
        $row->set('enabled', $enabled);
        $row->set('environment', self::environment());
        if ($newSecrets !== []) {
            try {
                $row->set('secrets_enc', $this->secrets->seal($tenant, $code, $allSecrets));
            } catch (SecretStoreException $e) {
                throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, $e->getMessage(), 503);
            }
            $row->set('secret_fields', $secretFields);
        }
        if ($changedSettings !== [] || $newSecrets !== []) {
            // New configuration: an old test result no longer says anything about it.
            $row->set('last_tested_at', null);
            $row->set('last_test_status', null);
            $row->set('last_test_message', null);
        }
        $row->set('status', $missing === [] ? 'configured' : 'not_configured');
        $table->saveOrFail($row);

        if ($changedSettings !== [] || $enabled !== $wasEnabled) {
            $this->audit->record($actor, 'integration.updated', 'integration', $code, [
                'changes' => $changedSettings,
                'enabled' => ['from' => $wasEnabled, 'to' => $enabled],
            ]);
        }
        if ($newSecrets !== []) {
            $this->audit->record($actor, 'integration.secret_replaced', 'integration', $code, [
                'fields' => array_keys($newSecrets),
            ]);
        }

        return $this->get($code);
    }

    /**
     * Removes all stored credentials of an integration and disables it.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $code Integration code.
     * @return array<string, mixed>
     */
    public function removeCredential(Actor $actor, string $code): array
    {
        IntegrationCatalog::get($code);
        $row = $this->row($code);
        if ($row !== null) {
            $removed = (array)$row->get('secret_fields');
            $row->set('secrets_enc', null);
            $row->set('secret_fields', []);
            $row->set('enabled', false);
            $row->set('last_tested_at', null);
            $row->set('last_test_status', null);
            $row->set('last_test_message', null);
            $settings = IntegrationCatalog::validateSettings($code, [], (array)$row->get('settings'));
            $complete = IntegrationCatalog::missing($code, $settings, []) === [];
            $row->set('status', $complete ? 'configured' : 'not_configured');
            self::table()->saveOrFail($row);
            $this->audit->record($actor, 'integration.secret_removed', 'integration', $code, ['fields' => $removed]);
        }

        return $this->get($code);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $code Integration code.
     * @param mixed $recipient Optional test email recipient.
     * @return array<string, mixed> `result` {ok, message} + integration.
     */
    public function test(Actor $actor, string $code, mixed $recipient): array
    {
        $definition = IntegrationCatalog::get($code);
        if (!$definition['testable']) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'This integration has no connection test; its values are checked when saved.',
                409,
            );
        }
        $tenant = TenantContextHolder::require()->uuid;
        $this->limiter->assertAllowed('integration.test', $code, 'integration_test');
        $this->limiter->hit('integration.test', $code, 'integration_test');

        if ($recipient !== null && $recipient !== '') {
            if (!is_string($recipient) || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                throw ApiException::validation(['recipient' => ['Enter a valid email address.']]);
            }
        } else {
            $recipient = null;
        }
        $row = $this->row($code);
        $settings = IntegrationCatalog::storeDefaults(
            $code,
            IntegrationCatalog::validateSettings($code, [], $row !== null ? (array)$row->get('settings') : []),
            $tenant,
        );
        $secretFields = $row !== null ? array_values(array_map('strval', (array)$row->get('secret_fields'))) : [];
        $missing = IntegrationCatalog::missing($code, $settings, $secretFields);
        if ($missing !== []) {
            throw ApiException::validation([
                'settings' => ['Save the required fields first: ' . implode(', ', $missing) . '.'],
            ]);
        }
        $secrets = $this->storedSecrets($row, $tenant, $code);

        $tester = $code === IntegrationCatalog::SMTP ? $this->smtpTester : $this->storageTester;
        $result = $tester->test($tenant, $settings, $secrets, $recipient);

        $table = self::table();
        $row ??= $table->newEntity([
            'integration_code' => $code,
            'enabled' => false,
            'environment' => self::environment(),
            'settings' => $settings,
        ], ['accessibleFields' => ['*' => true]]);
        $row->set('last_tested_at', DateTime::now());
        $row->set('last_test_status', $result->ok ? 'ok' : 'failed');
        $row->set('last_test_message', $result->message);
        $row->set('status', $result->ok ? 'configured' : 'error');
        $table->saveOrFail($row);
        $this->audit->record($actor, 'integration.tested', 'integration', $code, [
            'result' => $result->ok ? 'ok' : 'failed',
            'with_email' => $recipient !== null,
        ]);

        return ['result' => ['ok' => $result->ok, 'message' => $result->message], 'integration' => $this->get($code)];
    }

    /**
     * The store's own media storage (Phase 05 Addendum A, P5-D8): settings + decrypted keys when
     * the integration is enabled and complete; null otherwise (uploads are then blocked, P5-D9).
     *
     * @return array{settings: array<string, mixed>, secrets: array<string, string>}|null
     */
    public function mediaStorage(): ?array
    {
        $settings = $this->mediaSettings();
        if ($settings === null) {
            return null;
        }
        $tenant = TenantContextHolder::require()->uuid;
        $row = $this->row(IntegrationCatalog::STORAGE);
        try {
            $secrets = $row !== null && $row->get('secrets_enc') !== null
                ? $this->secrets->open($tenant, IntegrationCatalog::STORAGE, (string)$row->get('secrets_enc'))
                : [];
        } catch (SecretStoreException) {
            Log::error('Media storage keys could not be opened', ['tenant_uuid' => $tenant]);

            return null;
        }
        if (($secrets['access_key_id'] ?? '') === '' || ($secrets['secret_access_key'] ?? '') === '') {
            return null;
        }

        return ['settings' => $settings, 'secrets' => $secrets];
    }

    /**
     * Non-secret media storage settings when enabled and complete (e.g. for the storefront CSP).
     *
     * @return array<string, mixed>|null
     */
    public function mediaSettings(): ?array
    {
        $row = $this->row(IntegrationCatalog::STORAGE);
        if ($row === null || !$row->get('enabled')) {
            return null;
        }
        $settings = IntegrationCatalog::storeDefaults(
            IntegrationCatalog::STORAGE,
            IntegrationCatalog::validateSettings(IntegrationCatalog::STORAGE, [], (array)$row->get('settings')),
            TenantContextHolder::require()->uuid,
        );
        $secretFields = array_values(array_map('strval', (array)$row->get('secret_fields')));

        return IntegrationCatalog::missing(IntegrationCatalog::STORAGE, $settings, $secretFields) === []
            ? $settings
            : null;
    }

    /**
     * Store SMTP for sending (decision P4-D5): only when enabled AND the last test passed.
     *
     * @return array{transport: array<string, mixed>, from_email: string, from_name: string, reply_to: string|null}|null
     */
    public function activeSmtp(): ?array
    {
        $row = $this->row(IntegrationCatalog::SMTP);
        if ($row === null || !$row->get('enabled') || $row->get('last_test_status') !== 'ok') {
            return null;
        }
        $settings = IntegrationCatalog::validateSettings(IntegrationCatalog::SMTP, [], (array)$row->get('settings'));
        $secrets = $row->get('secrets_enc') !== null
            ? $this->storedSecrets($row, TenantContextHolder::require()->uuid, IntegrationCatalog::SMTP)
            : [];

        return [
            'transport' => SmtpTester::transportConfig($settings, $secrets),
            'from_email' => (string)$settings['from_email'],
            'from_name' => (string)$settings['from_name'],
            'reply_to' => $settings['reply_to'] !== '' ? (string)$settings['reply_to'] : null,
        ];
    }

    /**
     * Sending through the store's SMTP failed: show it on the integration (no silent fallback).
     *
     * @param string $code Integration code.
     * @return void
     */
    public function markSendFailure(string $code): void
    {
        $row = $this->row($code);
        if ($row === null) {
            return;
        }
        $row->set('status', 'error');
        $row->set('last_test_status', 'failed');
        $row->set('last_tested_at', DateTime::now());
        $row->set('last_test_message', 'An email could not be sent through this server. Test the connection again.');
        self::table()->saveOrFail($row);
    }

    /**
     * @param \Cake\Datasource\EntityInterface|null $row Integration row.
     * @param string $tenant Store uuid.
     * @param string $code Code.
     * @return array<string, string> Decrypted secrets ([] when none are stored).
     */
    private function storedSecrets(?EntityInterface $row, string $tenant, string $code): array
    {
        if ($row === null || $row->get('secrets_enc') === null) {
            return [];
        }

        return $this->open($tenant, $code, (string)$row->get('secrets_enc'));
    }

    /**
     * @param string $tenant Store uuid.
     * @param string $code Code.
     * @param string $sealed Sealed value.
     * @return array<string, string>
     */
    private function open(string $tenant, string $code, string $sealed): array
    {
        try {
            return $this->secrets->open($tenant, $code, $sealed);
        } catch (SecretStoreException $e) {
            Log::error('Integration secret could not be opened', ['tenant_uuid' => $tenant, 'integration' => $code]);
            throw new ApiException(
                ErrorCode::SERVICE_UNAVAILABLE,
                'The stored credential cannot be read on this server. Enter it again.',
                503,
                [],
                $e,
            );
        }
    }

    /**
     * @param string $code Code.
     * @return \Cake\Datasource\EntityInterface|null
     */
    private function row(string $code): ?EntityInterface
    {
        $row = self::table()->find()->where(['integration_code' => $code])->first();

        return $row instanceof EntityInterface ? $row : null;
    }

    /**
     * @return string development | staging | production (from APP_ENV)
     */
    private static function environment(): string
    {
        $env = (string)env('APP_ENV', 'production');

        if (in_array($env, ['development', 'test'], true)) {
            return 'development';
        }

        return $env === 'staging' ? 'staging' : 'production';
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('IntegrationConfigurations');
    }
}
