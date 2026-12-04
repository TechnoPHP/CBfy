<?php
declare(strict_types=1);

namespace App\Settings\Integration;

use App\Error\ApiException;
use App\Storage\TenantStorage;
use SensitiveParameter;

/**
 * Store integrations defined in code (Phase 04, brief §5): fields, which are secret, defaults,
 * validation and whether a connection test exists. A future integration (payments, tax,
 * shipping, CRM, …) is added here, with its tester, without any schema change.
 *
 * Field types: string, host, email, int, bool, enum, list (subset of options), pattern.
 */
final class IntegrationCatalog
{
    public const STORAGE = 'storage';
    public const SMTP = 'smtp';
    public const GOOGLE_MAPS = 'google_maps';
    public const GOOGLE_ANALYTICS = 'google_analytics';

    private const HOST_PATTERN = '/^(?=.{1,253}$)([A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)'
        . '(\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/';

    /**
     * @var array<string, array{label: string, description: string, testable: bool, fields: array<string, array<string, mixed>>, secrets: array<string, array<string, mixed>>}>|null Extra definitions (tests / later phases).
     */
    private static ?array $extra = null;

    /**
     * @return array<string, array{label: string, description: string, testable: bool, fields: array<string, array<string, mixed>>, secrets: array<string, array<string, mixed>>}>
     */
    public static function definitions(): array
    {
        $definitions = [
            self::STORAGE => [
                'label' => 'Media storage (S3)',
                'description' => 'Your own Amazon S3 bucket for all store images (logo, favicon, products, pages). '
                    . 'Use an IAM user that may only put, get and delete objects in this bucket and folder.',
                'testable' => true,
                'fields' => [
                    'bucket' => [
                        'type' => 'pattern',
                        'label' => 'Bucket',
                        'default' => '',
                        'pattern' => '/^(?!xn--)(?!.*\.\.)[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/',
                        'error' => 'Use a valid S3 bucket name: 3–63 lower-case letters, numbers, dots and hyphens.',
                        'required' => true,
                    ],
                    'region' => [
                        'type' => 'pattern',
                        'label' => 'Region',
                        'default' => '',
                        'pattern' => '/^[a-z]{2}(-gov|-iso[a-z]?)?-[a-z]+-\d{1,2}$/',
                        'error' => 'Use an AWS region such as ap-south-1.',
                        'required' => true,
                    ],
                    'folder' => [
                        'type' => 'folder',
                        'label' => 'Folder in the bucket (empty = bucket root)',
                        'default' => null,
                    ],
                    'cdn_url' => [
                        'type' => 'pattern',
                        'label' => 'CDN address (optional)',
                        'default' => '',
                        'pattern' => '#^https://[A-Za-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._~/-]*)?$#',
                        'error' => 'Use an address starting with https://, e.g. https://cdn.example.com.',
                    ],
                    'max_upload_mb' => [
                        'type' => 'int',
                        'label' => 'Largest upload (MB)',
                        'default' => 10,
                        'min' => 1,
                        'max' => 50,
                    ],
                    'allowed_types' => [
                        'type' => 'list',
                        'label' => 'Allowed file types',
                        'default' => ['jpg', 'png', 'webp', 'gif'],
                        'options' => ['jpg' => 'JPEG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'],
                    ],
                    'delivery' => [
                        'type' => 'enum',
                        'label' => 'Delivery',
                        'default' => 'public',
                        'options' => [
                            'public' => 'Public URL (CDN when available)',
                            'signed' => 'Private, signed links',
                        ],
                    ],
                ],
                'secrets' => [
                    'access_key_id' => ['label' => 'AWS access key ID', 'required' => true],
                    'secret_access_key' => ['label' => 'AWS secret access key', 'required' => true],
                ],
            ],
            self::SMTP => [
                'label' => 'Email (SMTP)',
                'description' => 'Send all store emails (admin invitations, password resets, customer emails) through '
                    . 'your own mail server. Used only when enabled and the last connection test passed.',
                'testable' => true,
                'fields' => [
                    'host' => ['type' => 'host', 'label' => 'SMTP host', 'default' => '', 'required' => true],
                    'port' => [
                        'type' => 'int',
                        'label' => 'Port',
                        'default' => 587,
                        'min' => 1,
                        'max' => 65535,
                        'required' => true,
                    ],
                    'encryption' => [
                        'type' => 'enum',
                        'label' => 'Encryption',
                        'default' => 'starttls',
                        'options' => [
                            'starttls' => 'STARTTLS',
                            'tls' => 'TLS / SSL',
                            'none' => 'None (not recommended)',
                        ],
                        'required' => true,
                    ],
                    'username' => ['type' => 'string', 'label' => 'Username', 'default' => '', 'max' => 254],
                    'from_name' => [
                        'type' => 'string',
                        'label' => 'From name',
                        'default' => '',
                        'max' => 100,
                        'required' => true,
                    ],
                    'from_email' => ['type' => 'email', 'label' => 'From email', 'default' => '', 'required' => true],
                    'reply_to' => ['type' => 'email', 'label' => 'Reply-to email', 'default' => ''],
                ],
                'secrets' => [
                    'password' => ['label' => 'Password'],
                ],
            ],
            self::GOOGLE_MAPS => [
                'label' => 'Google Maps',
                'description' => 'Maps and address suggestions on your storefront. This is a public BROWSER key: '
                    . 'restrict it in Google Cloud by HTTP referrer (your store domains) and to the Maps APIs you use.',
                'testable' => false,
                'fields' => [
                    'browser_key' => [
                        'type' => 'pattern',
                        'label' => 'Browser API key',
                        'default' => '',
                        'pattern' => '/^AIza[0-9A-Za-z_-]{35}$/',
                        'error' => 'A Google Maps browser key starts with "AIza" and has 39 characters.',
                        'required' => true,
                    ],
                    'storefront_map' => [
                        'type' => 'bool',
                        'label' => 'Show a map on the storefront',
                        'default' => true,
                    ],
                    'address_autocomplete' => [
                        'type' => 'bool',
                        'label' => 'Suggest addresses at checkout',
                        'default' => false,
                    ],
                ],
                'secrets' => [],
            ],
            self::GOOGLE_ANALYTICS => [
                'label' => 'Google Analytics',
                'description' => 'Visitor statistics for your storefront (never loaded in the admin). These IDs are '
                    . 'public; never enter a Google password.',
                'testable' => false,
                'fields' => [
                    'measurement_id' => [
                        'type' => 'pattern',
                        'label' => 'GA4 Measurement ID',
                        'default' => '',
                        'pattern' => '/^G-[A-Z0-9]{4,15}$/',
                        'error' => 'A GA4 Measurement ID looks like G-XXXXXXX.',
                        'required' => true,
                    ],
                    'tag_manager_id' => [
                        'type' => 'pattern',
                        'label' => 'Google Tag Manager ID (optional)',
                        'default' => '',
                        'pattern' => '/^GTM-[A-Z0-9]{4,12}$/',
                        'error' => 'A Tag Manager ID looks like GTM-XXXXXX.',
                    ],
                    'require_consent' => [
                        'type' => 'bool',
                        'label' => 'Load only after the visitor consents',
                        'default' => true,
                    ],
                ],
                'secrets' => [],
            ],
        ];

        return $definitions + (self::$extra ?? []);
    }

    /**
     * Integrations planned for later phases (shown as "coming later" in the admin).
     *
     * @return list<array{label: string, phase: string}>
     */
    public static function upcoming(): array
    {
        return [
            ['label' => 'Payment providers', 'phase' => '15'],
            ['label' => 'Tax provider', 'phase' => '11'],
            ['label' => 'Shipping carriers', 'phase' => '18'],
            ['label' => 'Marketing email service', 'phase' => '20'],
            ['label' => 'CRM / ERP', 'phase' => '24'],
        ];
    }

    /**
     * Test hook / later phases: register an extra integration definition.
     *
     * @param string $code Code.
     * @param array{label: string, description: string, testable: bool, fields: array<string, array<string, mixed>>, secrets: array<string, array<string, mixed>>} $definition Definition.
     * @return void
     */
    public static function register(string $code, array $definition): void
    {
        self::$extra[$code] = $definition;
    }

    /**
     * @return void
     */
    public static function resetExtra(): void
    {
        self::$extra = null;
    }

    /**
     * @param string $code Code.
     * @return array{label: string, description: string, testable: bool, fields: array<string, array<string, mixed>>, secrets: array<string, array<string, mixed>>}
     */
    public static function get(string $code): array
    {
        $definition = self::definitions()[$code] ?? null;
        if ($definition === null) {
            throw new ApiException('NOT_FOUND', 'Integration not found.', 404);
        }

        return $definition;
    }

    /**
     * Read-only values the platform decides (shown, never editable). Since Phase 05 Addendum A
     * (P5-D8) the store configures media storage itself, so no integration has any today.
     *
     * @param string $code Code.
     * @param string $tenantUuid Store uuid.
     * @return array<string, mixed>
     */
    public static function readOnly(string $code, string $tenantUuid): array
    {
        return [];
    }

    /**
     * Default settings that depend on the store: the media folder defaults to the store uuid, so
     * several stores can share one bucket without mixing files.
     *
     * @param string $code Code.
     * @param array<string, mixed> $settings Settings.
     * @param string $tenantUuid Store uuid.
     * @return array<string, mixed>
     */
    public static function storeDefaults(string $code, array $settings, string $tenantUuid): array
    {
        if ($code === self::STORAGE && ($settings['folder'] ?? null) === null) {
            $settings['folder'] = $tenantUuid;
        }

        return $settings;
    }

    /**
     * Validates submitted non-secret settings (partial) and merges them over $current.
     *
     * @param string $code Code.
     * @param array<string, mixed> $input Submitted settings.
     * @param array<string, mixed> $current Current settings.
     * @return array<string, mixed> Complete settings (defaults for missing keys).
     */
    public static function validateSettings(string $code, array $input, array $current): array
    {
        $fields = self::get($code)['fields'];
        $errors = [];
        $out = [];
        foreach ($fields as $name => $field) {
            $out[$name] = array_key_exists($name, $current) ? $current[$name] : $field['default'];
        }
        foreach ($input as $name => $value) {
            $field = $fields[$name] ?? null;
            if ($field === null) {
                $errors[(string)$name] = ['Unknown field.'];
                continue;
            }
            $result = self::validateField($field, $value);
            if (is_string($result) && str_starts_with($result, "\0")) {
                $errors[(string)$name] = [substr($result, 1)];
            } else {
                $out[$name] = $result;
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        return $out;
    }

    /**
     * Names of required fields that are empty (an integration can be enabled only when complete).
     *
     * @param string $code Code.
     * @param array<string, mixed> $settings Settings.
     * @param list<string> $secretFields Secrets that are set.
     * @return list<string>
     */
    public static function missing(string $code, array $settings, array $secretFields): array
    {
        $definition = self::get($code);
        $missing = [];
        foreach ($definition['fields'] as $name => $field) {
            if (($field['required'] ?? false) && in_array($settings[$name] ?? '', ['', null], true)) {
                $missing[] = $name;
            }
        }
        foreach ($definition['secrets'] as $name => $secret) {
            if (($secret['required'] ?? false) && !in_array($name, $secretFields, true)) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * Secret values submitted for this integration (non-empty strings only; empty = keep).
     *
     * @param string $code Code.
     * @param mixed $input Submitted secrets.
     * @return array<string, string>
     */
    public static function validateSecrets(string $code, #[SensitiveParameter] mixed $input): array
    {
        if ($input === null) {
            return [];
        }
        if (!is_array($input)) {
            throw ApiException::validation(['secrets' => ['Must be an object.']]);
        }
        $allowed = self::get($code)['secrets'];
        $out = [];
        foreach ($input as $name => $value) {
            if (!isset($allowed[$name])) {
                throw ApiException::validation([(string)$name => ['Unknown credential.']]);
            }
            if (!is_string($value) || $value === '') {
                continue;
            }
            if (strlen($value) > 1000) {
                throw ApiException::validation([(string)$name => ['Too long.']]);
            }
            $out[(string)$name] = $value;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $field Field definition.
     * @param mixed $value Value.
     * @return mixed Normalised value, or "\0<error>".
     */
    private static function validateField(array $field, mixed $value): mixed
    {
        $required = (bool)($field['required'] ?? false);
        switch ($field['type']) {
            case 'bool':
                return is_bool($value) ? $value : "\0Must be true or false.";
            case 'int':
                if (!is_int($value) && !(is_string($value) && preg_match('/^\d{1,6}$/', $value))) {
                    return "\0Enter a whole number.";
                }
                $value = (int)$value;
                if ($value < ($field['min'] ?? PHP_INT_MIN) || $value > ($field['max'] ?? PHP_INT_MAX)) {
                    return "\0Enter a number between {$field['min']} and {$field['max']}.";
                }

                return $value;
            case 'list':
                if (!is_array($value) || $value === []) {
                    return "\0Choose at least one.";
                }
                foreach ($value as $item) {
                    if (!is_string($item) || !array_key_exists($item, $field['options'])) {
                        return "\0Choose from the listed values.";
                    }
                }

                return array_values(array_unique($value));
            case 'enum':
                return is_string($value) && array_key_exists($value, $field['options'])
                    ? $value
                    : "\0Choose one of the listed values.";
            case 'folder':
                if (!is_string($value)) {
                    return "\0Enter a folder name.";
                }
                $folder = trim(trim($value), '/');

                return $folder === '' || TenantStorage::validFolder($folder)
                    ? $folder
                    : "\0Use letters, numbers, dots, hyphens and underscores, with / between folders.";
        }
        if (!is_string($value)) {
            return "\0Enter text.";
        }
        $value = trim($value);
        if ($value === '') {
            return $required ? "\0This field is required." : '';
        }

        return match ($field['type']) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false && strlen($value) <= 254
                ? $value
                : "\0Enter a valid email address.",
            'host' => preg_match(self::HOST_PATTERN, $value)
                ? strtolower($value)
                : "\0Enter a host name such as smtp.example.com.",
            'pattern' => preg_match((string)$field['pattern'], $value)
                ? $value
                : "\0" . ($field['error'] ?? 'Invalid format.'),
            default => mb_strlen($value) <= (int)($field['max'] ?? 254)
                ? $value
                : "\0Use at most " . ($field['max'] ?? 254) . ' characters.',
        };
    }
}
