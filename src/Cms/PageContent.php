<?php
declare(strict_types=1);

namespace App\Cms;

use App\Cms\Fields\FieldContext;
use App\Cms\Fields\FieldValidator;
use App\Cms\Widgets\WidgetRegistry;

/**
 * A page's content (Phase 06, plan §3): sections → columns → widgets, as validated JSON.
 *
 *   {"schema": 1, "sections": [{"id", "settings": {…}, "hidden_on": [], "columns": [
 *       {"id", "width": {"phone": 12, "tablet": 6, "desktop": 6}, "widgets": [
 *           {"id", "type", "settings": {…}, "hidden_on": []}]}]}]}
 *
 * Every value is checked against the widget's schema on save and again before publishing.
 */
final class PageContent
{
    public const SCHEMA = 1;

    public const MAX_SECTIONS = 60;

    public const MAX_COLUMNS = 4;

    public const MAX_WIDGETS_PER_COLUMN = 40;

    public const MAX_WIDGETS = 400;

    public const MAX_BYTES = 524288;

    public const DEVICES = ['phone', 'tablet', 'desktop'];

    private const ID = '/^[A-Za-z0-9_-]{1,32}$/';

    /**
     * Section settings (fixed, shared by every layout).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function sectionFields(): array
    {
        return [
            'width' => [
                'type' => 'select',
                'label' => 'Width',
                'options' => ['contained' => 'Page width', 'full' => 'Full width (edge to edge)'],
                'default' => 'contained',
            ],
            'background' => [
                'type' => 'theme_color',
                'label' => 'Background color',
                'allow' => ['none', 'background', 'surface', 'primary', 'secondary', 'accent'],
                'default' => 'none',
            ],
            'background_image' => ['type' => 'media', 'label' => 'Background image', 'default' => null],
            'overlay' => [
                'type' => 'select',
                'label' => 'Shade over the image',
                'options' => ['none' => 'None', 'light' => 'Light', 'dark' => 'Dark'],
                'default' => 'none',
            ],
            'padding' => [
                'type' => 'select',
                'label' => 'Space above and below',
                'options' => ['none' => 'None', 's' => 'Small', 'm' => 'Medium', 'l' => 'Large'],
                'default' => 'm',
            ],
            'align' => [
                'type' => 'select',
                'label' => 'Vertical alignment of columns',
                'options' => ['start' => 'Top', 'center' => 'Middle', 'end' => 'Bottom'],
                'default' => 'start',
            ],
        ];
    }

    /**
     * @return array<string, mixed> An empty page.
     */
    public static function empty(): array
    {
        return ['schema' => self::SCHEMA, 'sections' => []];
    }

    /**
     * @param mixed $content Content from a request.
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @param \App\Cms\Fields\FieldContext $context Lookups.
     * @return array{0: array<string, list<string>>, 1: array<string, mixed>} [errors by path, clean content]
     */
    public static function validate(mixed $content, WidgetRegistry $widgets, FieldContext $context): array
    {
        if (!is_array($content) || !is_array($content['sections'] ?? null) || !array_is_list($content['sections'])) {
            return [['content' => ['Send the page content as {"schema": 1, "sections": [...]}.']], self::empty()];
        }
        if (($content['schema'] ?? self::SCHEMA) !== self::SCHEMA) {
            return [['content.schema' => ['Unsupported content version.']], self::empty()];
        }
        $encoded = json_encode($content);
        if ($encoded === false || strlen($encoded) > self::MAX_BYTES) {
            return [['content' => ['The page is too large. Split it into several pages.']], self::empty()];
        }
        if (count($content['sections']) > self::MAX_SECTIONS) {
            return [['content.sections' => [sprintf('Use at most %d sections.', self::MAX_SECTIONS)]], self::empty()];
        }

        $errors = [];
        $ids = [];
        $total = 0;
        $sections = [];
        $id = function (mixed $value, string $path) use (&$errors, &$ids): string {
            if (!is_string($value) || !preg_match(self::ID, $value)) {
                $errors["{$path}.id"] = ['Invalid id.'];

                return '';
            }
            if (isset($ids[$value])) {
                $errors["{$path}.id"] = ['This id is used twice on the page.'];
            }
            $ids[$value] = true;

            return $value;
        };

        foreach ($content['sections'] as $s => $section) {
            $sp = "content.sections.{$s}";
            if (!is_array($section)) {
                $errors[$sp] = ['Invalid section.'];
                continue;
            }
            $sectionId = $id($section['id'] ?? null, $sp);
            [$settingErrors, $settings] = FieldValidator::validate(
                self::sectionFields(),
                $section['settings'] ?? [],
                $context,
                "{$sp}.settings",
            );
            $errors += $settingErrors;
            $columns = $section['columns'] ?? null;
            $badColumns = !is_array($columns) || !array_is_list($columns) || $columns === []
                || count($columns) > self::MAX_COLUMNS;
            if ($badColumns) {
                $errors["{$sp}.columns"] = [sprintf('A section has from 1 to %d columns.', self::MAX_COLUMNS)];
                continue;
            }
            $cleanColumns = [];
            foreach ($columns as $c => $column) {
                $cp = "{$sp}.columns.{$c}";
                if (!is_array($column)) {
                    $errors[$cp] = ['Invalid column.'];
                    continue;
                }
                $columnId = $id($column['id'] ?? null, $cp);
                $width = self::width($column['width'] ?? null, count($columns));
                if ($width === null) {
                    $errors["{$cp}.width"] = [
                        'Column widths are whole numbers from 1 to 12 for phone, tablet and desktop.',
                    ];
                }
                $list = $column['widgets'] ?? [];
                if (!is_array($list) || ($list !== [] && !array_is_list($list))) {
                    $errors["{$cp}.widgets"] = ['Send the widgets as a list.'];
                    continue;
                }
                if (count($list) > self::MAX_WIDGETS_PER_COLUMN) {
                    $errors["{$cp}.widgets"] = [
                        sprintf('Use at most %d widgets in a column.', self::MAX_WIDGETS_PER_COLUMN),
                    ];
                    continue;
                }
                $cleanWidgets = [];
                foreach ($list as $w => $widget) {
                    $wp = "{$cp}.widgets.{$w}";
                    $total++;
                    if (!is_array($widget)) {
                        $errors[$wp] = ['Invalid widget.'];
                        continue;
                    }
                    $widgetId = $id($widget['id'] ?? null, $wp);
                    $definition = is_string($widget['type'] ?? null) ? $widgets->get($widget['type']) : null;
                    if ($definition === null) {
                        $errors["{$wp}.type"] = ['Unknown widget.'];
                        continue;
                    }
                    [$widgetErrors, $widgetSettings] = FieldValidator::validate(
                        $definition->fields,
                        $widget['settings'] ?? [],
                        $context,
                        "{$wp}.settings",
                    );
                    $errors += $widgetErrors;
                    $hidden = self::hiddenOn($widget['hidden_on'] ?? []);
                    if ($hidden === null) {
                        $errors["{$wp}.hidden_on"] = ['Choose devices from phone, tablet and desktop.'];
                    }
                    $cleanWidgets[] = [
                        'id' => $widgetId,
                        'type' => $definition->type,
                        'settings' => $widgetSettings,
                        'hidden_on' => $hidden ?? [],
                    ];
                }
                $cleanColumns[] = [
                    'id' => $columnId,
                    'width' => $width ?? self::defaultWidth(count($columns)),
                    'widgets' => $cleanWidgets,
                ];
            }
            $hidden = self::hiddenOn($section['hidden_on'] ?? []);
            if ($hidden === null) {
                $errors["{$sp}.hidden_on"] = ['Choose devices from phone, tablet and desktop.'];
            }
            $sections[] = [
                'id' => $sectionId,
                'settings' => $settings,
                'hidden_on' => $hidden ?? [],
                'columns' => $cleanColumns,
            ];
        }
        if ($total > self::MAX_WIDGETS) {
            $errors['content'] = [sprintf('Use at most %d widgets on one page.', self::MAX_WIDGETS)];
        }

        return [$errors, ['schema' => self::SCHEMA, 'sections' => $sections]];
    }

    /**
     * Content for rendering: unknown widgets are skipped, settings resolved against the current
     * schemas (a newer widget manifest never breaks an old version).
     *
     * @param mixed $stored Stored content.
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @return array<string, mixed>
     */
    public static function resolve(mixed $stored, WidgetRegistry $widgets): array
    {
        $sections = [];
        foreach ((array)(is_array($stored) ? ($stored['sections'] ?? []) : []) as $section) {
            if (!is_array($section)) {
                continue;
            }
            $columns = [];
            $sectionColumns = array_values(array_filter((array)($section['columns'] ?? []), 'is_array'));
            foreach (array_slice($sectionColumns, 0, self::MAX_COLUMNS) as $column) {
                $list = [];
                foreach ((array)($column['widgets'] ?? []) as $widget) {
                    $definition = is_array($widget) && is_string($widget['type'] ?? null)
                        ? $widgets->get($widget['type'])
                        : null;
                    if ($definition === null) {
                        continue;
                    }
                    $list[] = [
                        'id' => (string)($widget['id'] ?? ''),
                        'type' => $definition->type,
                        'settings' => FieldValidator::resolve($definition->fields, $widget['settings'] ?? []),
                        'hidden_on' => self::hiddenOn($widget['hidden_on'] ?? []) ?? [],
                    ];
                }
                $columns[] = [
                    'id' => (string)($column['id'] ?? ''),
                    'width' => self::width($column['width'] ?? null, count($sectionColumns))
                        ?? self::defaultWidth(count($sectionColumns)),
                    'widgets' => $list,
                ];
            }
            if ($columns === []) {
                continue;
            }
            $sections[] = [
                'id' => (string)($section['id'] ?? ''),
                'settings' => FieldValidator::resolve(self::sectionFields(), $section['settings'] ?? []),
                'hidden_on' => self::hiddenOn($section['hidden_on'] ?? []) ?? [],
                'columns' => $columns,
            ];
        }

        return ['schema' => self::SCHEMA, 'sections' => $sections];
    }

    /**
     * Media ids and page uuids the content references.
     *
     * @param array<string, mixed> $content Clean or resolved content.
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @return array{media: list<int>, pages: list<string>}
     */
    public static function references(array $content, WidgetRegistry $widgets): array
    {
        $media = [];
        $pages = [];
        foreach ((array)($content['sections'] ?? []) as $section) {
            $refs = FieldValidator::references(self::sectionFields(), (array)($section['settings'] ?? []));
            $media = array_merge($media, $refs['media']);
            foreach ((array)($section['columns'] ?? []) as $column) {
                foreach ((array)($column['widgets'] ?? []) as $widget) {
                    $definition = $widgets->get((string)($widget['type'] ?? ''));
                    if ($definition === null) {
                        continue;
                    }
                    $refs = FieldValidator::references($definition->fields, (array)($widget['settings'] ?? []));
                    $media = array_merge($media, $refs['media']);
                    $pages = array_merge($pages, $refs['pages']);
                }
            }
        }

        return ['media' => array_values(array_unique($media)), 'pages' => array_values(array_unique($pages))];
    }

    /**
     * Widget types used by the content (CSP needs: video, map).
     *
     * @param array<string, mixed> $content Content.
     * @return list<string>
     */
    public static function widgetTypes(array $content): array
    {
        $types = [];
        foreach ((array)($content['sections'] ?? []) as $section) {
            foreach ((array)($section['columns'] ?? []) as $column) {
                foreach ((array)($column['widgets'] ?? []) as $widget) {
                    $types[(string)($widget['type'] ?? '')] = true;
                }
            }
        }

        return array_keys($types);
    }

    /**
     * @param mixed $value {phone, tablet, desktop}
     * @param int $columns Columns in the section.
     * @return array{phone: int, tablet: int, desktop: int}|null
     */
    private static function width(mixed $value, int $columns): ?array
    {
        if ($value === null) {
            return self::defaultWidth($columns);
        }
        if (!is_array($value)) {
            return null;
        }
        $out = [];
        foreach (self::DEVICES as $device) {
            $v = $value[$device] ?? null;
            if (!is_int($v) || $v < 1 || $v > 12) {
                return null;
            }
            $out[$device] = $v;
        }

        return $out;
    }

    /**
     * @param int $columns Columns.
     * @return array{phone: int, tablet: int, desktop: int}
     */
    private static function defaultWidth(int $columns): array
    {
        $desktop = intdiv(12, max(1, min(self::MAX_COLUMNS, $columns)));

        return ['phone' => 12, 'tablet' => $columns >= 3 ? 6 : $desktop, 'desktop' => $desktop];
    }

    /**
     * @param mixed $value List of devices.
     * @return list<string>|null
     */
    private static function hiddenOn(mixed $value): ?array
    {
        if (!is_array($value) || ($value !== [] && !array_is_list($value))) {
            return null;
        }
        foreach ($value as $device) {
            if (!in_array($device, self::DEVICES, true)) {
                return null;
            }
        }

        return array_values(array_unique($value));
    }
}
