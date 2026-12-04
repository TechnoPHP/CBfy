<?php
declare(strict_types=1);

namespace App\Cms\Render;

use App\Cms\PageContent;
use App\Cms\PageService;
use App\Cms\VideoUrl;
use App\Cms\Widgets\WidgetDefinition;
use App\Cms\Widgets\WidgetRegistry;
use App\Settings\AddressService;
use App\Settings\Integration\IntegrationCatalog;
use App\Settings\Integration\IntegrationService;
use App\Settings\SettingsCatalog;
use App\Storefront\Design\StorefrontAssetService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Prepares a page's content for the widget templates (Phase 06, renderer contract, plan §4).
 *
 * Templates receive only resolved, validated data:
 * - links → ['href' => …, 'external' => bool] or null (a link to a page that isn't live is null,
 *   so the template prints plain text)
 * - media → ['url', 'alt', 'width', 'height'] or null; media lists → lists of those
 * - videos → ['embed' => …, 'provider' => …] or null
 * - dates (countdown) → ['epoch_ms' => …, 'over' => bool] in the store time zone
 * - data-backed widgets get `$data` from CatalogFeed / locations; templates never query anything.
 */
final class PageRenderer
{
    public const MAP_ORIGIN = 'https://www.google.com';

    /**
     * @param \App\Cms\Widgets\WidgetRegistry $widgets Widgets.
     * @param \App\Cms\PageService $pages Pages (link targets).
     * @param \App\Storefront\Design\StorefrontAssetService $media Media.
     * @param \App\Settings\AddressService $addresses Locations (map widget).
     * @param \App\Settings\Integration\IntegrationService $integrations Google Maps.
     * @param \App\Cms\Render\CatalogFeed $catalog Products, categories, reviews.
     */
    public function __construct(
        private readonly WidgetRegistry $widgets,
        private readonly PageService $pages,
        private readonly StorefrontAssetService $media,
        private readonly AddressService $addresses,
        private readonly IntegrationService $integrations,
        private readonly CatalogFeed $catalog = new NoCatalogFeed(),
    ) {
    }

    /**
     * @param array<string, mixed> $content Resolved content (PageContent::resolve).
     * @param array<string, mixed> $context timezone, sample, page_uuid, form_token, form_state
     * @return array{sections: list<array<string, mixed>>, frames: list<string>, forms: bool, templates: array<string, string>}
     */
    public function build(array $content, array $context): array
    {
        $refs = PageContent::references($content, $this->widgets);
        $media = $this->media->info($refs['media']);
        $paths = $this->pages->livePaths($refs['pages']);
        $timezone = (string)($context['timezone'] ?? 'UTC');
        $sample = (bool)($context['sample'] ?? false);
        $frames = [];
        $forms = false;
        $templates = [];
        $sections = [];
        foreach ((array)$content['sections'] as $section) {
            $columns = [];
            $placed = 0;
            $shown = 0;
            foreach ($section['columns'] as $column) {
                $list = [];
                foreach ($column['widgets'] as $widget) {
                    $placed++;
                    $definition = $this->widgets->get($widget['type']);
                    if ($definition === null) {
                        continue;
                    }
                    $available = $this->widgets->available($definition);
                    if (!$available && !$sample) {
                        // Products / reviews don't exist yet: nothing on the public storefront (P6-D10).
                        continue;
                    }
                    $settings = $this->transform($definition->fields, $widget['settings'], $media, $paths, $timezone);
                    $data = $this->data($definition, $widget['settings'], $available);
                    if ($definition->type === 'video' && $settings['url'] !== null) {
                        $frames[] = VideoUrl::ORIGINS[$settings['url']['provider']];
                    }
                    if ($definition->type === 'map' && ($data['map_key'] ?? null) !== null) {
                        $frames[] = self::MAP_ORIGIN;
                    }
                    if (in_array($definition->type, ['contact_form', 'newsletter'], true)) {
                        $forms = true;
                    }
                    $templates[$definition->type] = $definition->template;
                    $shown++;
                    $list[] = [
                        'id' => $widget['id'],
                        'type' => $definition->type,
                        'visibility' => self::visibility($widget['hidden_on']),
                        'settings' => $settings,
                        'data' => $data,
                        'available' => $available,
                    ];
                }
                $w = $column['width'];
                $columns[] = [
                    'id' => $column['id'],
                    'class' => sprintf('col-%d col-md-%d col-lg-%d', $w['phone'], $w['tablet'], $w['desktop']),
                    'widgets' => $list,
                ];
            }
            if ($placed > 0 && $shown === 0) {
                // Every widget here waits for data that doesn't exist yet (products): no empty band.
                continue;
            }
            $s = $section['settings'];
            $background = is_int($s['background_image']) ? ($media[$s['background_image']] ?? null) : null;
            $sections[] = [
                'id' => $section['id'],
                'settings' => $s,
                'background_image' => $background,
                'visibility' => self::visibility($section['hidden_on']),
                'columns' => $columns,
            ];
        }

        return [
            'sections' => $sections,
            'frames' => array_values(array_unique($frames)),
            'forms' => $forms,
            'templates' => $templates,
        ];
    }

    /**
     * Bootstrap display classes for "hide on phone / tablet / desktop".
     *
     * @param list<string> $hidden Hidden devices.
     * @return string
     */
    public static function visibility(array $hidden): string
    {
        if ($hidden === []) {
            return '';
        }
        $classes = [];
        $classes[] = in_array('phone', $hidden, true) ? 'd-none' : 'd-block';
        $classes[] = in_array('tablet', $hidden, true) ? 'd-md-none' : 'd-md-block';
        $classes[] = in_array('desktop', $hidden, true) ? 'd-lg-none' : 'd-lg-block';

        return implode(' ', $classes);
    }

    /**
     * One image (a page's featured image for social sharing).
     *
     * @param mixed $id Media id.
     * @return array{url: string, alt: string, width: int, height: int}|null
     */
    public function image(mixed $id): ?array
    {
        return is_int($id) ? ($this->media->info([$id])[$id] ?? null) : null;
    }

    /**
     * @param array<string, array<string, mixed>> $fields Fields.
     * @param array<string, mixed> $values Resolved values.
     * @param array<int, array{url: string, alt: string, width: int, height: int}> $media Media.
     * @param array<string, string> $paths Live page paths.
     * @param string $timezone Store time zone.
     * @return array<string, mixed>
     */
    private function transform(array $fields, array $values, array $media, array $paths, string $timezone): array
    {
        $out = [];
        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;
            $out[$name] = match ($field['type']) {
                'link' => self::link($value, $paths),
                'media' => is_int($value) ? ($media[$value] ?? null) : null,
                'media_list' => array_values(array_filter(array_map(
                    fn($id) => is_int($id) ? ($media[$id] ?? null) : null,
                    (array)$value,
                ))),
                'video' => is_string($value) && ($video = VideoUrl::parse($value)) !== null
                    ? ['embed' => VideoUrl::embed($video), 'provider' => $video['provider']]
                    : null,
                'datetime' => self::moment($value, $timezone),
                'items' => array_map(
                    fn($item): array => $this->transform($field['fields'], (array)$item, $media, $paths, $timezone),
                    (array)$value,
                ),
                default => $value,
            };
        }

        return $out;
    }

    /**
     * @param \App\Cms\Widgets\WidgetDefinition $definition Widget.
     * @param array<string, mixed> $settings Resolved settings.
     * @param bool $available Data exists.
     * @return array<string, mixed>
     */
    private function data(WidgetDefinition $definition, array $settings, bool $available): array
    {
        switch ($definition->type) {
            case 'product_grid':
            case 'product_carousel':
                return ['items' => $available ? $this->catalog->products($settings['products']) : []];
            case 'product_highlights':
                return ['items' => $available ? $this->catalog->products([
                    'source' => (string)$settings['collection'],
                    'count' => (int)$settings['count'],
                    'category' => null,
                ]) : []];
            case 'category_grid':
            case 'category_carousel':
                $parent = trim((string)$settings['parent']);

                return ['items' => $available
                    ? $this->catalog->categories($parent === '' ? null : $parent, (int)$settings['count'])
                    : []];
            case 'reviews':
                return ['items' => $available
                    ? $this->catalog->reviews((int)$settings['count'], (int)$settings['min_rating'])
                    : []];
            case 'map':
                return $this->mapData();
        }

        return [];
    }

    /**
     * @return array{location: array<string, mixed>|null, map_key: string|null, destination: string|null}
     */
    private function mapData(): array
    {
        $location = null;
        foreach ($this->addresses->list() as $address) {
            if (!empty($address['is_primary']) && !empty($address['is_active'])) {
                $location = $address;
                break;
            }
        }
        if ($location === null) {
            return ['location' => null, 'map_key' => null, 'destination' => null];
        }
        $countries = SettingsCatalog::options('countries');
        $location['country_name'] = $countries[(string)$location['country_code']] ?? (string)$location['country_code'];
        $hasPin = $location['latitude'] !== null && $location['longitude'] !== null;
        $destination = $hasPin
            ? $location['latitude'] . ',' . $location['longitude']
            : implode(', ', array_filter([
                $location['line1'], $location['line2'] ?? null, $location['city'],
                $location['postal_code'] ?? null, $location['country_name'],
            ]));
        $key = null;
        try {
            $maps = $this->integrations->get(IntegrationCatalog::GOOGLE_MAPS);
            if ($maps['enabled'] && ($maps['settings']['storefront_map'] ?? false) === true) {
                $key = (string)$maps['settings']['browser_key'];
            }
        } catch (Throwable) {
            $key = null;
        }

        return ['location' => $location, 'map_key' => $key !== '' ? $key : null, 'destination' => $destination];
    }

    /**
     * @param mixed $value Link value.
     * @param array<string, string> $paths Live page paths.
     * @return array{href: string, external: bool}|null
     */
    private static function link(mixed $value, array $paths): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $href = match ($value['kind'] ?? 'none') {
            'home' => '/',
            'stores' => '/stores',
            'page' => $paths[(string)($value['page'] ?? '')] ?? null,
            'url' => is_string($value['url'] ?? null) ? $value['url'] : null,
            default => null,
        };
        if ($href === null || $href === '') {
            return null;
        }

        return ['href' => $href, 'external' => str_starts_with($href, 'https://')];
    }

    /**
     * @param mixed $value 'YYYY-MM-DDTHH:MM' in the store time zone.
     * @param string $timezone Time zone.
     * @return array{epoch_ms: int, over: bool, label: string}|null
     */
    private static function moment(mixed $value, string $timezone): ?array
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            $zone = new DateTimeZone($timezone);
            $when = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone);
        } catch (Throwable) {
            return null;
        }
        if ($when === false) {
            return null;
        }

        return [
            'epoch_ms' => $when->getTimestamp() * 1000,
            'over' => $when->getTimestamp() <= time(),
            'label' => $when->format('j M Y, H:i'),
        ];
    }
}
