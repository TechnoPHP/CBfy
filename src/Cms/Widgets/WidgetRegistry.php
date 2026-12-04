<?php
declare(strict_types=1);

namespace App\Cms\Widgets;

use App\Cms\Fields\FieldValidator;
use Cake\Core\Configure;
use JsonException;

/**
 * The page-builder widgets (Phase 06, plan §4), shipped as folders:
 *
 *   storefront/widgets/<type>/widget.json   name, category, icon, description, requires, fields
 *   storefront/widgets/<type>/template.php  the renderer
 *
 * Adding a widget = adding its folder; nothing else changes. A layout may restyle a widget with
 * storefront/layouts/<code>/templates/element/widget/<type>.php. A broken widget is skipped (never
 * offered) and reported by problems(); a test checks every shipped widget. Extra roots (Configure
 * `Storefront.widgetPaths`) let tests add test-only widgets.
 */
class WidgetRegistry
{
    private const TYPE = '/^[a-z][a-z0-9_]{1,39}$/';

    public const REQUIREMENTS = ['products', 'reviews'];

    /**
     * @var array<string, \App\Cms\Widgets\WidgetDefinition>|null
     */
    private ?array $widgets = null;

    /**
     * @var list<string>
     */
    private array $problems = [];

    /**
     * @param list<string>|null $roots Folders containing <type>/widget.json (default: ROOT/storefront/widgets + Configure).
     * @param list<string> $availableData Data sources that exist (Phase 07 adds products, …).
     */
    public function __construct(
        private readonly ?array $roots = null,
        private readonly array $availableData = [],
    ) {
    }

    /**
     * @return array<string, \App\Cms\Widgets\WidgetDefinition>
     */
    public function all(): array
    {
        $this->load();

        return $this->widgets ?? [];
    }

    /**
     * @param string $type Type.
     * @return \App\Cms\Widgets\WidgetDefinition|null
     */
    public function get(string $type): ?WidgetDefinition
    {
        return $this->all()[$type] ?? null;
    }

    /**
     * Whether the widget's data exists (products, reviews). Widgets whose data doesn't exist yet
     * can be placed and configured, show samples in previews and render nothing publicly (P6-D10).
     *
     * @param \App\Cms\Widgets\WidgetDefinition $widget Widget.
     * @return bool
     */
    public function available(WidgetDefinition $widget): bool
    {
        return $widget->requires === null || in_array($widget->requires, $this->availableData, true);
    }

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        $this->load();

        return $this->problems;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_values(array_map(
            fn(WidgetDefinition $w): array => $w->toArray($this->available($w)),
            $this->all(),
        ));
    }

    /**
     * @return void
     */
    private function load(): void
    {
        if ($this->widgets !== null) {
            return;
        }
        $roots = $this->roots ?? array_merge(
            [ROOT . DS . 'storefront' . DS . 'widgets'],
            array_values(array_filter((array)Configure::read('Storefront.widgetPaths', []), 'is_string')),
        );
        $widgets = [];
        foreach ($roots as $root) {
            foreach (glob($root . DS . '*' . DS . 'widget.json') ?: [] as $file) {
                $widget = $this->loadWidget($file);
                if ($widget !== null) {
                    if (isset($widgets[$widget->type])) {
                        $this->problems[] = "Widget {$widget->type}: a widget with this type already exists";
                        continue;
                    }
                    $widgets[$widget->type] = $widget;
                }
            }
        }
        $order = array_keys(WidgetDefinition::CATEGORIES);
        uasort($widgets, function (WidgetDefinition $a, WidgetDefinition $b) use ($order): int {
            $byCategory = array_search($a->category, $order, true) <=> array_search($b->category, $order, true);

            return $byCategory !== 0 ? $byCategory : strcmp($a->name, $b->name);
        });
        $this->widgets = $widgets;
    }

    /**
     * @param string $file widget.json
     * @return \App\Cms\Widgets\WidgetDefinition|null
     */
    private function loadWidget(string $file): ?WidgetDefinition
    {
        $folder = basename(dirname($file));
        try {
            $data = json_decode((string)file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->problems[] = "Widget {$folder}: invalid JSON";

            return null;
        }
        if (!is_array($data)) {
            $this->problems[] = "Widget {$folder}: invalid JSON";

            return null;
        }
        $problems = [];
        $type = $data['type'] ?? null;
        if (!is_string($type) || !preg_match(self::TYPE, $type) || $type !== $folder) {
            $problems[] = 'type must match the folder name';
        }
        foreach (['name', 'description', 'icon'] as $key) {
            if (!is_string($data[$key] ?? null) || $data[$key] === '') {
                $problems[] = "{$key} is required";
            }
        }
        if (!array_key_exists((string)($data['category'] ?? ''), WidgetDefinition::CATEGORIES)) {
            $problems[] = 'category must be one of ' . implode(', ', array_keys(WidgetDefinition::CATEGORIES));
        }
        $requires = $data['requires'] ?? null;
        if ($requires !== null && !in_array($requires, self::REQUIREMENTS, true)) {
            $problems[] = 'requires must be null or one of ' . implode(', ', self::REQUIREMENTS);
        }
        $problems = array_merge($problems, FieldValidator::schemaProblems($data['fields'] ?? null));
        $template = dirname($file) . DS . 'template.php';
        if (!is_file($template)) {
            $problems[] = 'missing template.php';
        }
        if ($problems !== []) {
            $this->problems[] = "Widget {$folder}: " . implode('; ', $problems);

            return null;
        }

        /** @var array<string, array<string, mixed>> $fields */
        $fields = $data['fields'];

        return new WidgetDefinition(
            (string)$type,
            (string)$data['name'],
            (string)$data['category'],
            (string)$data['icon'],
            (string)$data['description'],
            is_string($requires) ? $requires : null,
            $fields,
            $template,
        );
    }
}
