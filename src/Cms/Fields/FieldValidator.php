<?php
declare(strict_types=1);

namespace App\Cms\Fields;

use App\Cms\RichText;
use App\Cms\VideoUrl;
use App\Storefront\Design\LayoutSettingsValidator;
use App\Storefront\Design\ThemeTokens;
use DateTimeImmutable;

/**
 * Validates widget (and section) settings against a field schema (Phase 06, plan §4).
 *
 * Field types are a fixed list; a widget manifest using any other type is invalid. Values are
 * data only: text is escaped on output, rich text is cleaned by HTMLPurifier, links are https /
 * mailto / tel / site-relative or a reference to a page, media are ids from the media library,
 * colors are theme color NAMES (never hex, P6-D12), videos are YouTube/Vimeo links.
 *
 * Layout settings (Phase 05) keep LayoutSettingsValidator; the shared types follow the same rules.
 */
final class FieldValidator
{
    public const TYPES = [
        'text', 'richtext', 'select', 'boolean', 'integer', 'link', 'media', 'media_list',
        'theme_color', 'video', 'datetime', 'email', 'items', 'product_source',
    ];

    public const LINK_KINDS = ['none', 'home', 'stores', 'page', 'url'];

    public const PRODUCT_SOURCES = [
        'featured' => 'Featured products',
        'new' => 'Newest products',
        'best_selling' => 'Best-selling products',
        'category' => 'Products from a category',
    ];

    private const NAME = '/^[a-z][a-z0-9_]{0,39}$/';

    /**
     * Problems in a field schema (used when loading a widget manifest).
     *
     * @param mixed $fields Field definitions (name => definition).
     * @param string $where Prefix for messages.
     * @param bool $nested Inside an `items` field (no nested items).
     * @return list<string>
     */
    public static function schemaProblems(mixed $fields, string $where = '', bool $nested = false): array
    {
        if (!is_array($fields) || ($fields !== [] && array_is_list($fields))) {
            return ["{$where}fields must be an object"];
        }
        $problems = [];
        foreach ($fields as $name => $field) {
            $at = $where . $name;
            if (!preg_match(self::NAME, (string)$name) || !is_array($field)) {
                $problems[] = "invalid field {$at}";
                continue;
            }
            $type = $field['type'] ?? null;
            if (!in_array($type, self::TYPES, true) || !is_string($field['label'] ?? null)) {
                $problems[] = "field {$at} needs a known type and a label";
                continue;
            }
            $problem = match ($type) {
                'select' => is_array($field['options'] ?? null) && $field['options'] !== []
                    && !array_is_list($field['options'])
                    ? null : 'needs options',
                'integer' => is_int($field['min'] ?? null) && is_int($field['max'] ?? null)
                    && $field['min'] <= $field['max']
                    ? null : 'needs min and max',
                'text', 'richtext' => is_int($field['max'] ?? null) && $field['max'] > 0 ? null : 'needs max',
                'media_list' => is_int($field['max'] ?? null) && $field['max'] > 0 ? null : 'needs max',
                'product_source' => is_int($field['min'] ?? null) && is_int($field['max'] ?? null)
                    ? null : 'needs min and max',
                'theme_color' => self::colorAllowProblem($field),
                'items' => $nested ? 'cannot be nested' : (
                    is_int($field['min'] ?? null) && is_int($field['max'] ?? null) && $field['min'] <= $field['max']
                    ? null : 'needs min and max'
                ),
                default => null,
            };
            if ($problem !== null) {
                $problems[] = "field {$at} {$problem}";
                continue;
            }
            if ($type === 'items') {
                $inner = self::schemaProblems($field['fields'] ?? null, $at . '.', true);
                if ($inner !== []) {
                    $problems = array_merge($problems, $inner);
                    continue;
                }
            }
            if (!array_key_exists('default', $field)) {
                $problems[] = "field {$at} needs a default";
                continue;
            }
            [$errors] = self::checkField($field, $field['default'], FieldContext::permissive(), $at);
            if ($errors !== []) {
                $problems[] = "default of {$at} is invalid: " . implode(' ', array_merge(...array_values($errors)));
            }
        }

        return $problems;
    }

    /**
     * Validate a whole settings object. Missing fields get their default; unknown fields are
     * refused.
     *
     * @param array<string, array<string, mixed>> $fields Field definitions.
     * @param mixed $values Values from a request.
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @param string $path Error path prefix (e.g. "sections.0.columns.1.widgets.2.settings").
     * @return array{0: array<string, list<string>>, 1: array<string, mixed>} [errors by path, clean values]
     */
    public static function validate(array $fields, mixed $values, FieldContext $context, string $path): array
    {
        if ($values === null || $values === []) {
            $values = [];
        } elseif (!is_array($values) || array_is_list($values)) {
            return [[$path => ['Send the settings as an object.']], []];
        }
        $errors = [];
        $clean = [];
        foreach ($values as $name => $value) {
            if (!isset($fields[$name])) {
                $errors["{$path}.{$name}"] = ['Unknown setting.'];
            }
        }
        foreach ($fields as $name => $field) {
            $value = array_key_exists($name, $values) ? $values[$name] : $field['default'];
            [$fieldErrors, $normal] = self::checkField($field, $value, $context, "{$path}.{$name}");
            $errors += $fieldErrors;
            $clean[$name] = $fieldErrors === [] ? $normal : $field['default'];
        }

        return [$errors, $clean];
    }

    /**
     * Settings for rendering: stored values that are still valid, defaults for the rest (a
     * changed manifest never breaks an old version).
     *
     * @param array<string, array<string, mixed>> $fields Field definitions.
     * @param mixed $stored Stored values.
     * @return array<string, mixed>
     */
    public static function resolve(array $fields, mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $out = [];
        foreach ($fields as $name => $field) {
            $value = $field['default'];
            if (array_key_exists($name, $stored)) {
                [$errors, $normal] = self::checkField($field, $stored[$name], FieldContext::permissive(), $name);
                if ($errors === []) {
                    $value = $normal;
                }
            }
            $out[$name] = $value;
        }

        return $out;
    }

    /**
     * Media ids and page uuids referenced by settings (usage tracking, link resolution).
     *
     * @param array<string, array<string, mixed>> $fields Field definitions.
     * @param array<string, mixed> $values Clean values.
     * @return array{media: list<int>, pages: list<string>}
     */
    public static function references(array $fields, array $values): array
    {
        $media = [];
        $pages = [];
        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;
            switch ($field['type']) {
                case 'media':
                    if (is_int($value)) {
                        $media[] = $value;
                    }
                    break;
                case 'media_list':
                    foreach ((array)$value as $id) {
                        if (is_int($id)) {
                            $media[] = $id;
                        }
                    }
                    break;
                case 'link':
                    if (is_array($value) && ($value['kind'] ?? null) === 'page' && is_string($value['page'] ?? null)) {
                        $pages[] = $value['page'];
                    }
                    break;
                case 'items':
                    foreach ((array)$value as $item) {
                        $inner = self::references($field['fields'], (array)$item);
                        $media = array_merge($media, $inner['media']);
                        $pages = array_merge($pages, $inner['pages']);
                    }
                    break;
            }
        }

        return ['media' => array_values(array_unique($media)), 'pages' => array_values(array_unique($pages))];
    }

    /**
     * Theme color names a `theme_color` field may use.
     *
     * @return list<string>
     */
    public static function colorNames(): array
    {
        $names = [];
        foreach (ThemeTokens::definitions() as $name => $definition) {
            if (($definition['type'] ?? null) === 'color') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $field Field definition.
     * @param mixed $value Value.
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @param string $path Error path.
     * @return array{0: array<string, list<string>>, 1: mixed} [errors, normalised value]
     */
    public static function checkField(array $field, mixed $value, FieldContext $context, string $path): array
    {
        if ($field['type'] === 'items') {
            return self::checkItems($field, $value, $context, $path);
        }
        [$error, $normal] = self::check($field, $value, $context);

        return $error === null ? [[], $normal] : [[$path => [$error]], null];
    }

    /**
     * @param array<string, mixed> $field Items field.
     * @param mixed $value Value.
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @param string $path Path.
     * @return array{0: array<string, list<string>>, 1: mixed}
     */
    private static function checkItems(array $field, mixed $value, FieldContext $context, string $path): array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            return [[$path => ['Send a list.']], null];
        }
        $count = count($value);
        if ($count < $field['min'] || $count > $field['max']) {
            return [[$path => [sprintf('Add from %d to %d entries.', $field['min'], $field['max'])]], null];
        }
        $errors = [];
        $clean = [];
        foreach ($value as $i => $item) {
            [$itemErrors, $itemClean] = self::validate($field['fields'], $item, $context, "{$path}.{$i}");
            $errors += $itemErrors;
            $clean[] = $itemClean;
        }

        return [$errors, $errors === [] ? $clean : null];
    }

    /**
     * @param array<string, mixed> $field Field definition.
     * @param mixed $value Value.
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @return array{0: string|null, 1: mixed} [error, normalised value]
     */
    private static function check(array $field, mixed $value, FieldContext $context): array
    {
        switch ($field['type']) {
            case 'boolean':
                return is_bool($value) ? [null, $value] : ['Choose yes or no.', null];
            case 'integer':
                return is_int($value) && $value >= $field['min'] && $value <= $field['max']
                    ? [null, $value]
                    : [sprintf('Use a whole number from %d to %d.', $field['min'], $field['max']), null];
            case 'select':
                return (is_string($value) || is_int($value)) && array_key_exists((string)$value, $field['options'])
                    ? [null, (string)$value]
                    : ['Choose one of the listed values.', null];
            case 'text':
                return self::checkText($field, $value);
            case 'richtext':
                if (!is_string($value)) {
                    return ['Enter text.', null];
                }
                if (strlen($value) > 200000) {
                    return ['The text is too long.', null];
                }
                $clean = RichText::clean($value);
                if (mb_strlen(RichText::text($clean)) > $field['max'] || strlen($clean) > 60000) {
                    return ["Use at most {$field['max']} characters.", null];
                }

                return [null, $clean];
            case 'link':
                return self::checkLink($value, $context);
            case 'media':
                if ($value === null) {
                    return [null, null];
                }

                return is_int($value) && $context->mediaKind($value) !== null
                    ? [null, $value]
                    : ['Choose an image from the media library.', null];
            case 'media_list':
                if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
                    return ['Choose images from the media library.', null];
                }
                foreach ($value as $id) {
                    if (!is_int($id) || $context->mediaKind($id) === null) {
                        return ['One of the images no longer exists. Choose another one.', null];
                    }
                }
                $value = array_values(array_unique($value));
                if (count($value) > $field['max']) {
                    return ["Choose at most {$field['max']} images.", null];
                }

                return [null, $value];
            case 'theme_color':
                $allowed = self::allowedColors($field);

                return is_string($value) && in_array($value, $allowed, true)
                    ? [null, $value]
                    : ['Choose one of the theme colors.', null];
            case 'video':
                if ($value === '' || $value === null) {
                    return [null, ''];
                }

                return is_string($value) && VideoUrl::parse($value) !== null
                    ? [null, trim($value)]
                    : ['Use a YouTube or Vimeo link, such as https://www.youtube.com/watch?v=…', null];
            case 'datetime':
                if ($value === '' || $value === null) {
                    return [null, ''];
                }
                if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
                    return ['Choose a date and time.', null];
                }
                $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);

                return $date !== false && $date->format('Y-m-d\TH:i') === $value
                    ? [null, $value]
                    : ['Choose a valid date and time.', null];
            case 'email':
                if ($value === '' || $value === null) {
                    return [null, ''];
                }

                return is_string($value) && strlen($value) <= 254 && !preg_match('/[\r\n]/', $value)
                    && filter_var(trim($value), FILTER_VALIDATE_EMAIL) !== false
                    ? [null, trim($value)]
                    : ['Enter a valid email address.', null];
            case 'product_source':
                return self::checkProductSource($field, $value);
        }

        return ['Unsupported setting.', null];
    }

    /**
     * @param array<string, mixed> $field Field.
     * @param mixed $value Value.
     * @return array{0: string|null, 1: mixed}
     */
    private static function checkText(array $field, mixed $value): array
    {
        if (!is_string($value)) {
            return ['Enter text.', null];
        }
        $pattern = !empty($field['multiline']) ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($pattern, $value)) {
            return ['Remove special control characters.', null];
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $field['max']) {
            return ["Use at most {$field['max']} characters.", null];
        }
        if (!empty($field['required']) && $value === '') {
            return ['This is required.', null];
        }

        return [null, $value];
    }

    /**
     * @param mixed $value {kind, page?, url?}
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @return array{0: string|null, 1: mixed}
     */
    private static function checkLink(mixed $value, FieldContext $context): array
    {
        if (!is_array($value) || !in_array($value['kind'] ?? null, self::LINK_KINDS, true)) {
            return ['Choose where the link goes.', null];
        }
        $kind = (string)$value['kind'];
        if ($kind === 'page') {
            $uuid = $value['page'] ?? null;
            if (!is_string($uuid) || !preg_match('/^[0-9a-f-]{36}$/', $uuid) || !$context->pageExists($uuid)) {
                return ['Choose one of your pages.', null];
            }

            return [null, ['kind' => 'page', 'page' => $uuid]];
        }
        if ($kind === 'url') {
            $url = $value['url'] ?? null;
            if (!is_string($url) || !self::validLinkUrl($url)) {
                return [
                    'Use a link starting with https://, mailto:, tel: or a page on this store starting with /.',
                    null,
                ];
            }

            return [null, ['kind' => 'url', 'url' => trim($url)]];
        }

        return [null, ['kind' => $kind]];
    }

    /**
     * https://…, site-relative /path, mailto:address or tel:number.
     *
     * @param string $url URL.
     * @return bool
     */
    public static function validLinkUrl(string $url): bool
    {
        $url = trim($url);
        if (preg_match('/^mailto:/i', $url)) {
            $address = substr($url, 7);

            return strlen($url) <= 254 && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
        }
        if (preg_match('/^tel:/i', $url)) {
            return (bool)preg_match('/^tel:\+?[0-9 ()\-.]{3,30}$/i', $url);
        }

        return LayoutSettingsValidator::validUrl($url);
    }

    /**
     * @param array<string, mixed> $field Field.
     * @param mixed $value {source, count, category?}
     * @return array{0: string|null, 1: mixed}
     */
    private static function checkProductSource(array $field, mixed $value): array
    {
        if (!is_array($value) || !array_key_exists((string)($value['source'] ?? ''), self::PRODUCT_SOURCES)) {
            return ['Choose which products to show.', null];
        }
        $count = $value['count'] ?? null;
        if (!is_int($count) || $count < $field['min'] || $count > $field['max']) {
            return [sprintf('Show from %d to %d products.', $field['min'], $field['max']), null];
        }
        $category = $value['category'] ?? null;
        if ($value['source'] === 'category') {
            if (!is_string($category) || !preg_match('/^[a-z0-9][a-z0-9-]{0,119}$/', $category)) {
                return ['Choose a category.', null];
            }
        } else {
            $category = null;
        }

        return [null, ['source' => (string)$value['source'], 'count' => $count, 'category' => $category]];
    }

    /**
     * @param array<string, mixed> $field theme_color field.
     * @return list<string>
     */
    private static function allowedColors(array $field): array
    {
        $names = array_merge(['none'], self::colorNames());
        $allow = $field['allow'] ?? null;

        return is_array($allow) ? array_values(array_intersect(array_map('strval', $allow), $names)) : $names;
    }

    /**
     * @param array<string, mixed> $field theme_color field.
     * @return string|null
     */
    private static function colorAllowProblem(array $field): ?string
    {
        $allow = $field['allow'] ?? null;
        if ($allow === null) {
            return null;
        }
        if (!is_array($allow) || !array_is_list($allow) || $allow === []) {
            return 'allow must be a list of theme color names';
        }
        $names = array_merge(['none'], self::colorNames());
        foreach ($allow as $name) {
            if (!in_array($name, $names, true)) {
                return 'allow lists an unknown color: ' . substr((string)$name, 0, 30);
            }
        }

        return null;
    }
}
