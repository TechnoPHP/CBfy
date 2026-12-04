<?php
declare(strict_types=1);

namespace App\Storefront\Design;

/**
 * Validates layout settings against a layout's settings schema (Phase 05).
 *
 * Field types are a fixed list (select, boolean, integer, text, url, asset, social_links); a
 * manifest using any other type is invalid. Values are data only: text is escaped on output,
 * URLs are https or site-relative, assets must be uploaded images of the right kind.
 */
final class LayoutSettingsValidator
{
    public const FIELD_TYPES = ['select', 'boolean', 'integer', 'text', 'url', 'asset', 'social_links'];

    public const SOCIAL_NETWORKS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'x' => 'X (Twitter)',
        'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn',
        'pinterest' => 'Pinterest',
        'tiktok' => 'TikTok',
        'whatsapp' => 'WhatsApp',
    ];

    /**
     * Problems in a settings schema (used when loading a manifest).
     *
     * @param mixed $schema Schema from layout.json.
     * @return list<string>
     */
    public static function schemaProblems(mixed $schema): array
    {
        if (!is_array($schema) || $schema === [] || array_is_list($schema)) {
            return ['settings must be an object of groups'];
        }
        $problems = [];
        foreach ($schema as $group => $definition) {
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string)$group)) {
                $problems[] = "invalid group name {$group}";
                continue;
            }
            $valid = is_array($definition)
                && is_string($definition['label'] ?? null)
                && is_array($definition['fields'] ?? null);
            if (!$valid) {
                $problems[] = "group {$group} needs a label and fields";
                continue;
            }
            foreach ($definition['fields'] as $name => $field) {
                $where = "{$group}.{$name}";
                if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', (string)$name) || !is_array($field)) {
                    $problems[] = "invalid field {$where}";
                    continue;
                }
                $type = $field['type'] ?? null;
                if (!in_array($type, self::FIELD_TYPES, true) || !is_string($field['label'] ?? null)) {
                    $problems[] = "field {$where} needs a known type and a label";
                    continue;
                }
                if ($type === 'select' && (!is_array($field['options'] ?? null) || $field['options'] === [])) {
                    $problems[] = "select {$where} needs options";
                    continue;
                }
                if ($type === 'integer' && (!is_int($field['min'] ?? null) || !is_int($field['max'] ?? null))) {
                    $problems[] = "integer {$where} needs min and max";
                    continue;
                }
                if ($type === 'text' && !is_int($field['max'] ?? null)) {
                    $problems[] = "text {$where} needs max";
                    continue;
                }
                if ($type === 'asset' && !in_array($field['kind'] ?? null, ['logo', 'favicon'], true)) {
                    $problems[] = "asset {$where} needs kind logo or favicon";
                    continue;
                }
                if (!array_key_exists('default', $field)) {
                    $problems[] = "field {$where} needs a default";
                    continue;
                }
                $noAssets = fn(): ?string => null;
                if ($field['default'] !== null && self::check($field, $field['default'], $noAssets) !== null) {
                    $problems[] = "default of {$where} is invalid";
                }
            }
        }

        return $problems;
    }

    /**
     * Validate a partial settings object (group => field => value).
     *
     * @param array<string, array{label: string, fields: array<string, array<string, mixed>>}> $schema Schema.
     * @param mixed $settings Settings from a request.
     * @param callable(int): ?string $assetKind Kind of an uploaded asset id, null if it doesn't exist.
     * @return array{0: array<string, list<string>>, 1: array<string, array<string, mixed>>} [errors, clean values]
     */
    public static function validate(array $schema, mixed $settings, callable $assetKind): array
    {
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            return [['layout_settings' => ['Send the layout settings as an object.']], []];
        }
        $errors = [];
        $clean = [];
        foreach ($settings as $group => $values) {
            $fields = $schema[$group]['fields'] ?? null;
            if ($fields === null || !is_array($values)) {
                $errors[(string)$group] = ['Unknown settings group for this layout.'];
                continue;
            }
            foreach ($values as $name => $value) {
                $field = $fields[$name] ?? null;
                $key = "{$group}.{$name}";
                if ($field === null) {
                    $errors[$key] = ['Unknown setting for this layout.'];
                    continue;
                }
                $error = self::check($field, $value, $assetKind);
                if ($error !== null) {
                    $errors[$key] = [$error];
                    continue;
                }
                $clean[$group][$name] = self::normalise($field, $value);
            }
        }

        return [$errors, $clean];
    }

    /**
     * Full settings: defaults, overlaid with every stored value that is still valid for the
     * current schema (fields removed from a newer manifest are dropped; new fields get defaults).
     *
     * @param array<string, array{label: string, fields: array<string, array<string, mixed>>}> $schema Schema.
     * @param mixed $stored Stored settings for this layout.
     * @param callable(int): ?string|null $assetKind Asset lookup; null skips asset checks.
     * @return array<string, array<string, mixed>>
     */
    public static function resolve(array $schema, mixed $stored, ?callable $assetKind = null): array
    {
        $stored = is_array($stored) ? $stored : [];
        $lookup = $assetKind ?? fn(int $id): string => '*';
        $out = [];
        foreach ($schema as $group => $definition) {
            foreach ($definition['fields'] as $name => $field) {
                $value = $field['default'];
                if (is_array($stored[$group] ?? null) && array_key_exists($name, $stored[$group])) {
                    $candidate = $stored[$group][$name];
                    if ($candidate === null || self::check($field, $candidate, $lookup) === null) {
                        $value = $candidate === null ? null : self::normalise($field, $candidate);
                    }
                }
                $out[$group][$name] = $value;
            }
        }

        return $out;
    }

    /**
     * Ids of every asset the settings reference.
     *
     * @param array<string, array{label: string, fields: array<string, array<string, mixed>>}> $schema Schema.
     * @param array<string, mixed> $settings Settings.
     * @return list<int>
     */
    public static function assetIds(array $schema, array $settings): array
    {
        $ids = [];
        foreach ($schema as $group => $definition) {
            foreach ($definition['fields'] as $name => $field) {
                $value = $settings[$group][$name] ?? null;
                if ($field['type'] === 'asset' && is_int($value)) {
                    $ids[] = $value;
                }
            }
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $field Field definition.
     * @param mixed $value Value.
     * @param callable(int): ?string $assetKind Asset lookup ('*' accepts any kind).
     * @return string|null Error.
     */
    private static function check(array $field, mixed $value, callable $assetKind): ?string
    {
        switch ($field['type']) {
            case 'boolean':
                return is_bool($value) ? null : 'Choose yes or no.';
            case 'integer':
                return is_int($value) && $value >= $field['min'] && $value <= $field['max']
                    ? null
                    : sprintf('Use a whole number from %d to %d.', $field['min'], $field['max']);
            case 'select':
                return (is_string($value) || is_int($value)) && array_key_exists((string)$value, $field['options'])
                    ? null
                    : 'Choose one of the listed values.';
            case 'text':
                if (!is_string($value)) {
                    return 'Enter text.';
                }
                $pattern = !empty($field['multiline']) ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
                if (preg_match($pattern, $value)) {
                    return 'Remove special control characters.';
                }

                return mb_strlen(trim($value)) <= $field['max'] ? null : "Use at most {$field['max']} characters.";
            case 'url':
                return is_string($value) && ($value === '' || self::validUrl($value))
                    ? null
                    : 'Use a link starting with https:// or a page on this store starting with /.';
            case 'asset':
                if ($value === null) {
                    return null;
                }
                if (!is_int($value)) {
                    return 'Choose an uploaded image.';
                }
                $kind = $assetKind($value);
                if ($kind === null) {
                    return 'This image no longer exists. Choose another one.';
                }

                return $kind === '*' || $kind === $field['kind']
                    ? null
                    : "Choose an image uploaded as a {$field['kind']}.";
            case 'social_links':
                if (!is_array($value) || ($value !== [] && array_is_list($value))) {
                    return 'Send the social links as an object.';
                }
                foreach ($value as $network => $url) {
                    if (!isset(self::SOCIAL_NETWORKS[$network])) {
                        return 'Unknown social network: ' . substr((string)$network, 0, 30) . '.';
                    }
                    if (!is_string($url) || ($url !== '' && !self::validUrl($url, false))) {
                        return 'Social links must start with https://.';
                    }
                }

                return null;
        }

        return 'Unsupported setting.';
    }

    /**
     * @param array<string, mixed> $field Field.
     * @param mixed $value Valid value.
     * @return mixed
     */
    private static function normalise(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'text', 'url' => trim((string)$value),
            'select' => (string)$value,
            'social_links' => array_filter(
                array_map(fn($url): string => trim((string)$url), (array)$value),
                fn(string $url): bool => $url !== '',
            ),
            default => $value,
        };
    }

    /**
     * https URL, or (when allowed) a site-relative path like /pages/about.
     *
     * @param string $value Value.
     * @param bool $allowRelative Allow /path.
     * @return bool
     */
    private static function validUrl(string $value, bool $allowRelative = true): bool
    {
        $value = trim($value);
        if (strlen($value) > 254 || preg_match('/[\s\x00-\x1F\x7F<>"\'\\\\]/', $value)) {
            return false;
        }
        if ($allowRelative && preg_match('@^/(?!/)[A-Za-z0-9\-._~/%?#=&+]*$@', $value)) {
            return true;
        }

        return (bool)preg_match('~^https://[A-Za-z0-9.-]+(?::\d{1,5})?(?:[/?#][^\s]*)?$~i', $value);
    }
}
