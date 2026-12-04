<?php
declare(strict_types=1);

namespace App\Storefront\Design;

/**
 * The shared theme contract (Phase 05, docs/STOREFRONT_DESIGN.md §3).
 *
 * A theme is a set of named tokens (colors + fonts). Every layout styles itself ONLY with these
 * tokens (CSS custom properties --sf-<token>), so any theme works with any layout.
 *
 * Adding a token later: add it to definitions() with a `fallback` (an existing token whose value
 * it takes when a theme doesn't set it). Older themes and stored custom themes keep working.
 */
final class ThemeTokens
{
    /**
     * Curated system font stacks (no external font services, nothing to license).
     * Stacks from modernfontstacks.com (CC0).
     */
    public const FONTS = [
        'system' => [
            'label' => 'System UI',
            'stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        ],
        'humanist' => [
            'label' => 'Humanist sans',
            'stack' => 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif',
        ],
        'geometric' => [
            'label' => 'Geometric sans',
            'stack' => 'Avenir, Montserrat, Corbel, "URW Gothic", source-sans-pro, sans-serif',
        ],
        'old_style' => [
            'label' => 'Old style serif',
            'stack' => '"Iowan Old Style", "Palatino Linotype", "URW Palladio L", P052, serif',
        ],
        'transitional' => [
            'label' => 'Transitional serif',
            'stack' => 'Charter, "Bitstream Charter", "Sitka Text", Cambria, serif',
        ],
        'slab' => [
            'label' => 'Slab serif',
            'stack' => 'Rockwell, "Rockwell Nova", "Roboto Slab", "DejaVu Serif", "Sitka Small", serif',
        ],
        'monospace' => [
            'label' => 'Monospace',
            'stack' => 'ui-monospace, "Cascadia Code", "Source Code Pro", Menlo, Consolas, monospace',
        ],
    ];

    public const HEADING_WEIGHTS = ['400', '500', '600', '700', '800'];

    /**
     * Text/background pairs checked against WCAG AA (4.5:1).
     *
     * @var list<array{0: string, 1: string, 2: string}> [text token, background token, label]
     */
    public const CONTRAST_PAIRS = [
        ['text', 'background', 'Text on page background'],
        ['text', 'surface', 'Text on cards'],
        ['muted_text', 'background', 'Secondary text on page background'],
        ['link', 'background', 'Links on page background'],
        ['on_primary', 'primary', 'Button text on primary color'],
        ['on_secondary', 'secondary', 'Text on secondary color'],
        ['header_text', 'header_bg', 'Header text'],
        ['footer_text', 'footer_bg', 'Footer text'],
        ['announcement_text', 'announcement_bg', 'Announcement bar text'],
    ];

    public const AA_RATIO = 4.5;

    /**
     * @return array<string, array{group: string, type: string, label: string, fallback?: string, min?: int, max?: int, default?: mixed}>
     */
    public static function definitions(): array
    {
        $color = fn(string $label, ?string $fallback = null): array => array_filter([
            'group' => 'colors',
            'type' => 'color',
            'label' => $label,
            'fallback' => $fallback,
        ], fn($v) => $v !== null);

        return [
            'primary' => $color('Primary (buttons, highlights)'),
            'on_primary' => $color('Text on primary'),
            'secondary' => $color('Secondary'),
            'on_secondary' => $color('Text on secondary'),
            'accent' => $color('Accent (badges, sale)'),
            'background' => $color('Page background'),
            'surface' => $color('Cards and panels'),
            'text' => $color('Text'),
            'muted_text' => $color('Secondary text'),
            'border' => $color('Borders'),
            'link' => $color('Links', 'primary'),
            'header_bg' => $color('Header background', 'background'),
            'header_text' => $color('Header text', 'text'),
            'footer_bg' => $color('Footer background', 'secondary'),
            'footer_text' => $color('Footer text', 'on_secondary'),
            'announcement_bg' => $color('Announcement bar background', 'primary'),
            'announcement_text' => $color('Announcement bar text', 'on_primary'),
            'success' => $color('Success'),
            'danger' => $color('Error / danger'),
            'heading_font' => ['group' => 'fonts', 'type' => 'font', 'label' => 'Heading font', 'default' => 'system'],
            'body_font' => ['group' => 'fonts', 'type' => 'font', 'label' => 'Body font', 'default' => 'system'],
            'base_size' => [
                'group' => 'fonts',
                'type' => 'integer',
                'label' => 'Base text size (px)',
                'min' => 14,
                'max' => 18,
                'default' => 16,
            ],
            'heading_weight' => [
                'group' => 'fonts',
                'type' => 'weight',
                'label' => 'Heading weight',
                'default' => '700',
            ],
        ];
    }

    /**
     * Validate a full or partial token set.
     *
     * @param mixed $tokens Tokens from a theme file or a request.
     * @param bool $complete Require every token without a fallback/default (theme files, stored themes).
     * @return array<string, list<string>> token => errors (empty when valid)
     */
    public static function validate(mixed $tokens, bool $complete): array
    {
        if (!is_array($tokens) || ($tokens !== [] && array_is_list($tokens))) {
            return ['tokens' => ['Send the theme colors as an object.']];
        }
        $definitions = self::definitions();
        $errors = [];
        foreach ($tokens as $name => $value) {
            $definition = $definitions[$name] ?? null;
            if ($definition === null) {
                $errors[(string)$name] = ['Unknown theme setting.'];
                continue;
            }
            $error = self::check($definition, $value);
            if ($error !== null) {
                $errors[(string)$name] = [$error];
            }
        }
        if ($complete) {
            foreach ($definitions as $name => $definition) {
                $optional = isset($definition['fallback']) || array_key_exists('default', $definition);
                if (!$optional && !array_key_exists($name, $tokens)) {
                    $errors[$name] = ['This color is required.'];
                }
            }
        }

        return $errors;
    }

    /**
     * Fill fallbacks and defaults; drop unknown tokens. Input must be valid.
     *
     * @param array<string, mixed> $tokens Tokens.
     * @return array<string, string|int>
     */
    public static function resolve(array $tokens): array
    {
        $definitions = self::definitions();
        $out = [];
        foreach ($definitions as $name => $definition) {
            if (array_key_exists($name, $tokens)) {
                $value = $tokens[$name];
                $out[$name] = $definition['type'] === 'integer' ? (int)$value : strtolower((string)$value);
            }
        }
        foreach ($definitions as $name => $definition) {
            if (isset($out[$name])) {
                continue;
            }
            if (isset($definition['fallback'])) {
                $out[$name] = $out[$definition['fallback']] ?? '#000000';
            } elseif (array_key_exists('default', $definition)) {
                $out[$name] = $definition['default'];
            }
        }

        return $out;
    }

    /**
     * CSS custom properties for a resolved token set. Values are validated (hex colors, numbers,
     * font stacks from FONTS), so the output cannot carry CSS from a store.
     *
     * @param array<string, string|int> $tokens Resolved tokens.
     * @return string e.g. "--sf-primary:#1d4ed8;--sf-heading-font:…;"
     */
    public static function css(array $tokens): string
    {
        $css = '';
        foreach (self::definitions() as $name => $definition) {
            $value = $tokens[$name] ?? null;
            if ($value === null || self::check($definition, $value) !== null) {
                continue;
            }
            $var = '--sf-' . str_replace('_', '-', $name);
            $css .= match ($definition['type']) {
                'color' => "{$var}:{$value};{$var}-rgb:" . implode(',', self::rgb((string)$value)) . ';',
                'font' => "{$var}:" . (self::FONTS[(string)$value] ?? self::FONTS['system'])['stack'] . ';',
                'integer' => "{$var}:{$value}px;",
                default => "{$var}:{$value};",
            };
        }

        return $css;
    }

    /**
     * Contrast problems of a resolved token set.
     *
     * @param array<string, string|int> $tokens Resolved tokens.
     * @return list<array{text: string, background: string, label: string, ratio: float}>
     */
    public static function contrastWarnings(array $tokens): array
    {
        $out = [];
        foreach (self::CONTRAST_PAIRS as [$text, $background, $label]) {
            if (!isset($tokens[$text], $tokens[$background])) {
                continue;
            }
            $ratio = self::contrast((string)$tokens[$text], (string)$tokens[$background]);
            if ($ratio < self::AA_RATIO) {
                $out[] = ['text' => $text, 'background' => $background, 'label' => $label, 'ratio' => round($ratio, 2)];
            }
        }

        return $out;
    }

    /**
     * WCAG 2.x contrast ratio of two #rrggbb colors.
     *
     * @param string $a Color.
     * @param string $b Color.
     * @return float 1–21
     */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @return array<string, string> code => label
     */
    public static function fontOptions(): array
    {
        return array_map(fn(array $font): string => $font['label'], self::FONTS);
    }

    /**
     * @param array{type: string, min?: int, max?: int} $definition Definition.
     * @param mixed $value Value.
     * @return string|null Error.
     */
    private static function check(array $definition, mixed $value): ?string
    {
        return match ($definition['type']) {
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)
                ? null
                : 'Use a color like #1a2b3c.',
            'font' => is_string($value) && isset(self::FONTS[$value]) ? null : 'Choose one of the listed fonts.',
            'weight' => (is_string($value) || is_int($value)) && in_array((string)$value, self::HEADING_WEIGHTS, true)
                ? null
                : 'Choose one of the listed weights.',
            'integer' => is_int($value) && $value >= ($definition['min'] ?? PHP_INT_MIN)
                && $value <= ($definition['max'] ?? PHP_INT_MAX)
                ? null
                : sprintf('Use a whole number from %d to %d.', $definition['min'] ?? 0, $definition['max'] ?? 0),
            default => 'Unsupported setting.',
        };
    }

    /**
     * @param string $hex #rrggbb
     * @return array{0: int, 1: int, 2: int}
     */
    private static function rgb(string $hex): array
    {
        return [
            (int)hexdec(substr($hex, 1, 2)),
            (int)hexdec(substr($hex, 3, 2)),
            (int)hexdec(substr($hex, 5, 2)),
        ];
    }

    /**
     * @param string $hex #rrggbb
     * @return float
     */
    private static function luminance(string $hex): float
    {
        $channels = array_map(function (int $c): float {
            $s = $c / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
