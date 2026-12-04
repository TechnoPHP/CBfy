<?php
declare(strict_types=1);

namespace App\Cms\Menu;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Cms\Fields\FieldValidator;
use App\Cms\PageService;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Settings\AddressService;
use Cake\Cache\Cache;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;

/**
 * Storefront menus (Phase 06, P6-D9, CR-03 / P6-D15 … P6-D17).
 *
 * - Two locations: `header` (the main menu: any depth, may contain the "Product categories" source
 *   item that expands into the category tree) and `footer` (two levels).
 * - The whole tree is saved in one request (validated, transactional). No draft: saving changes
 *   the live menu, audited.
 * - Rendering hides links to pages that aren't live, expands sources, caps the result at 8 levels
 *   and 1,000 links, and is cached per store (MenuCache).
 * - A location without a saved menu shows the automatic navigation (Home, Our stores).
 */
final class MenuService
{
    public const LOCATIONS = [
        'header' => ['name' => 'Main menu', 'max_depth' => null],
        'footer' => ['name' => 'Footer menu', 'max_depth' => 2],
    ];

    public const SOURCES = [
        'categories' => [
            'label' => 'Product categories',
            'description' => 'Your product categories at every level, kept up to date automatically.',
            'requires' => 'products',
        ],
    ];

    public const MAX_ITEMS = 500;

    public const RENDER_DEPTH = 8;

    public const RENDER_LINKS = 1000;

    private const KINDS = ['page', 'home', 'stores', 'url', 'source'];

    /**
     * @param \App\Cms\PageService $pages Pages.
     * @param \App\Settings\AddressService $addresses Locations ("Our stores").
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param array<string, \App\Cms\Menu\MenuSource> $sources Available sources (Phase 07 adds categories).
     */
    public function __construct(
        private readonly PageService $pages,
        private readonly AddressService $addresses,
        private readonly AuditLogger $audit,
        private readonly array $sources = [],
    ) {
    }

    /**
     * Both menus for the editor.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $menus = [];
        foreach (self::LOCATIONS as $location => $definition) {
            $menus[$location] = $this->forEditor($location);
        }
        $sources = [];
        foreach (self::SOURCES as $code => $source) {
            $sources[] = ['code' => $code, 'available' => isset($this->sources[$code])] + $source;
        }

        return [
            'menus' => $menus,
            'sources' => $sources,
            'pages' => $this->pages->linkTargets(),
            'has_locations' => $this->addresses->storefront()['locator'] !== [],
        ];
    }

    /**
     * Replace a menu's whole tree.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $location header|footer
     * @param mixed $items Tree: [{label, link: {kind, page?, url?, source?}, new_tab, children: [...]}]
     * @return array<string, mixed>
     */
    public function save(Actor $actor, string $location, mixed $items): array
    {
        $definition = $this->location($location);
        $exists = $this->pages->existsLookup();
        $errors = [];
        $count = 0;
        $sourceCount = 0;
        $clean = $this->validateItems(
            $items,
            'items',
            1,
            $definition['max_depth'],
            $exists,
            $errors,
            $count,
            $sourceCount,
        );
        if ($count > self::MAX_ITEMS) {
            $errors['items'] = [sprintf('A menu can have at most %d items.', self::MAX_ITEMS)];
        }
        if ($sourceCount > 1) {
            $errors['items'] = ['Add the product categories only once.'];
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        $menus = self::menus();
        $menus->getConnection()->transactional(function () use ($menus, $location, $definition, $clean): void {
            $menu = $menus->find()->where(['location' => $location])->epilog('FOR UPDATE')->first();
            if (!$menu instanceof EntityInterface) {
                $menu = $menus->saveOrFail($menus->newEntity([
                    'uuid' => Text::uuid(),
                    'name' => $definition['name'],
                    'location' => $location,
                ], ['accessibleFields' => ['*' => true]]));
            }
            $items = self::items();
            $items->deleteAll(['menu_id' => $menu->get('id')]);
            $this->insertItems((int)$menu->get('id'), null, $clean);
            $menu->set('modified', DateTime::now());
            $menus->saveOrFail($menu);
        });
        MenuCache::clear();
        $this->audit->record($actor, 'menu.updated', 'menu', $location, ['items' => $count]);

        return $this->forEditor($location);
    }

    /**
     * Go back to the automatic navigation for a location.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string $location Location.
     * @return array<string, mixed>
     */
    public function reset(Actor $actor, string $location): array
    {
        $this->location($location);
        self::menus()->deleteAll(['location' => $location]);
        MenuCache::clear();
        $this->audit->record($actor, 'menu.reset', 'menu', $location);

        return $this->forEditor($location);
    }

    /**
     * The menu as the storefront shows it, or null when the location has no saved menu (the caller
     * shows the automatic navigation).
     *
     * @param string $location header|footer
     * @param bool $sample Staff preview: sample categories when the store has none.
     * @return list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}>|null
     */
    public function render(string $location, bool $sample = false): ?array
    {
        $this->location($location);
        if (!$sample) {
            $cached = Cache::read(MenuCache::key($location), MenuCache::CONFIG);
            if (is_array($cached) && array_key_exists('items', $cached)) {
                return $cached['items'];
            }
        }
        $menu = self::menus()->find()->where(['location' => $location])->first();
        $items = null;
        if ($menu instanceof EntityInterface) {
            $tree = $this->tree((int)$menu->get('id'));
            $pageIds = [];
            array_walk_recursive($tree, function ($value, $key) use (&$pageIds): void {
                if ($key === 'page' && is_string($value)) {
                    $pageIds[] = $value;
                }
            });
            $paths = $this->pages->livePaths(array_values(array_unique($pageIds)));
            $hasLocations = $this->addresses->storefront()['locator'] !== [];
            $links = 0;
            $items = $this->renderItems($tree, 1, $paths, $hasLocations, $sample, $links);
        }
        if (!$sample) {
            Cache::write(MenuCache::key($location), ['items' => $items], MenuCache::CONFIG);
        }

        return $items;
    }

    /**
     * @param string $location Location.
     * @return array<string, mixed>
     */
    private function forEditor(string $location): array
    {
        $definition = $this->location($location);
        $menu = self::menus()->find()->where(['location' => $location])->first();

        return [
            'location' => $location,
            'name' => $definition['name'],
            'max_depth' => $definition['max_depth'],
            'saved' => $menu instanceof EntityInterface,
            'modified' => $menu instanceof EntityInterface ? $menu->get('modified')?->toIso8601String() : null,
            'items' => $menu instanceof EntityInterface ? $this->tree((int)$menu->get('id')) : [],
        ];
    }

    /**
     * Stored tree (editor format).
     *
     * @param int $menuId Menu id.
     * @return list<array<string, mixed>>
     */
    private function tree(int $menuId): array
    {
        $rows = self::items()->find()
            ->where(['menu_id' => $menuId])
            ->orderBy(['position' => 'ASC', 'id' => 'ASC'])
            ->all();
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[(int)($row->get('parent_id') ?? 0)][] = $row;
        }
        $uuids = [];
        foreach ($rows as $row) {
            if ($row->get('page_id') !== null) {
                $uuids[(int)$row->get('page_id')] = true;
            }
        }
        $pageUuids = $uuids === [] ? [] : TableRegistry::getTableLocator()->get('Pages')
            ->find('list', keyField: 'id', valueField: 'uuid')
            ->where(['id IN' => array_keys($uuids)])
            ->toArray();
        $build = function (int $parent, int $depth) use (&$build, $byParent, $pageUuids): array {
            $out = [];
            if ($depth > 64) {
                return $out;
            }
            foreach ($byParent[$parent] ?? [] as $row) {
                $kind = (string)$row->get('link_kind');
                $link = ['kind' => $kind];
                if ($kind === 'page') {
                    $link['page'] = $pageUuids[(int)$row->get('page_id')] ?? null;
                } elseif ($kind === 'url') {
                    $link['url'] = (string)$row->get('url');
                } elseif ($kind === 'source') {
                    $link['source'] = (string)$row->get('source');
                }
                $out[] = [
                    'label' => (string)$row->get('label'),
                    'link' => $link,
                    'new_tab' => (bool)$row->get('new_tab'),
                    'children' => $build((int)$row->get('id'), $depth + 1),
                ];
            }

            return $out;
        };

        return $build(0, 1);
    }

    /**
     * @param list<array<string, mixed>> $tree Stored tree.
     * @param int $depth Depth.
     * @param array<string, string> $paths Live page paths.
     * @param bool $hasLocations "Our stores" exists.
     * @param bool $sample Preview.
     * @param int $links Links so far (cap).
     * @return list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}>
     */
    private function renderItems(
        array $tree,
        int $depth,
        array $paths,
        bool $hasLocations,
        bool $sample,
        int &$links,
    ): array {
        $out = [];
        if ($depth > self::RENDER_DEPTH) {
            return $out;
        }
        foreach ($tree as $item) {
            if ($links >= self::RENDER_LINKS) {
                break;
            }
            $link = $item['link'];
            if ($link['kind'] === 'source') {
                $source = $this->sources[(string)($link['source'] ?? '')] ?? ($sample ? new SampleCategories() : null);
                if ($source === null) {
                    continue;
                }
                foreach ($this->capped($source->items(), $depth, $links) as $expanded) {
                    $out[] = $expanded;
                }
                continue;
            }
            $href = match ($link['kind']) {
                'home' => '/',
                'stores' => $hasLocations ? '/stores' : null,
                'url' => (string)$link['url'],
                'page' => is_string($link['page'] ?? null) ? ($paths[$link['page']] ?? null) : null,
                default => null,
            };
            if ($href === null) {
                continue;
            }
            $links++;
            $out[] = [
                'label' => (string)$item['label'],
                'href' => $href,
                'new_tab' => (bool)$item['new_tab'],
                'children' => $this->renderItems($item['children'], $depth + 1, $paths, $hasLocations, $sample, $links),
            ];
        }

        return $out;
    }

    /**
     * Source items, capped in depth and count.
     *
     * @param list<array<string, mixed>> $items Items.
     * @param int $depth Depth of the first level.
     * @param int $links Links so far.
     * @return list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}>
     */
    private function capped(array $items, int $depth, int &$links): array
    {
        $out = [];
        if ($depth > self::RENDER_DEPTH) {
            return $out;
        }
        foreach ($items as $item) {
            if ($links >= self::RENDER_LINKS) {
                break;
            }
            $links++;
            $out[] = [
                'label' => (string)$item['label'],
                'href' => (string)$item['href'],
                'new_tab' => false,
                'children' => $this->capped(
                    is_array($item['children'] ?? null)
                        ? array_values(array_filter($item['children'], 'is_array'))
                        : [],
                    $depth + 1,
                    $links,
                ),
            ];
        }

        return $out;
    }

    /**
     * @param mixed $items Items.
     * @param string $path Error path.
     * @param int $depth Depth.
     * @param int|null $maxDepth Max depth (null = unlimited).
     * @param callable(string): bool $exists Page exists.
     * @param array<string, list<string>> $errors Errors.
     * @param int $count Items counted.
     * @param int $sourceCount Source items counted.
     * @return list<array<string, mixed>>
     */
    private function validateItems(
        mixed $items,
        string $path,
        int $depth,
        ?int $maxDepth,
        callable $exists,
        array &$errors,
        int &$count,
        int &$sourceCount,
    ): array {
        if (!is_array($items) || ($items !== [] && !array_is_list($items))) {
            $errors[$path] = ['Send the menu items as a list.'];

            return [];
        }
        if ($maxDepth !== null && $depth > $maxDepth && $items !== []) {
            $errors[$path] = ["This menu has at most {$maxDepth} levels."];

            return [];
        }
        $clean = [];
        foreach ($items as $i => $item) {
            $at = "{$path}.{$i}";
            $count++;
            if ($count > self::MAX_ITEMS) {
                return $clean;
            }
            if (!is_array($item)) {
                $errors[$at] = ['Invalid menu item.'];
                continue;
            }
            $link = $item['link'] ?? null;
            $kind = is_array($link) ? ($link['kind'] ?? null) : null;
            if (!in_array($kind, self::KINDS, true)) {
                $errors["{$at}.link"] = ['Choose where the item goes.'];
                continue;
            }
            $label = $item['label'] ?? '';
            if ($kind === 'source') {
                $source = $link['source'] ?? null;
                if (!is_string($source) || !isset(self::SOURCES[$source])) {
                    $errors["{$at}.link"] = ['Unknown automatic menu.'];
                    continue;
                }
                $sourceCount++;
                if (($item['children'] ?? []) !== []) {
                    $errors["{$at}.children"] = ['The product categories bring their own sub-items.'];
                }
                $clean[] = [
                    'label' => self::SOURCES[$source]['label'],
                    'link' => ['kind' => 'source', 'source' => $source],
                    'new_tab' => false,
                    'children' => [],
                ];
                continue;
            }
            $badLabel = !is_string($label) || trim($label) === '' || mb_strlen(trim($label)) > 80
                || preg_match('/[\x00-\x1F\x7F]/', $label);
            if ($badLabel) {
                $errors["{$at}.label"] = ['Enter a label of at most 80 characters.'];
            }
            $cleanLink = ['kind' => $kind];
            if ($kind === 'page') {
                $page = $link['page'] ?? null;
                if (!is_string($page) || !preg_match('/^[0-9a-f-]{36}$/', $page) || !$exists($page)) {
                    $errors["{$at}.link"] = ['Choose one of your pages.'];
                }
                $cleanLink['page'] = $page;
            } elseif ($kind === 'url') {
                $url = $link['url'] ?? null;
                if (!is_string($url) || !FieldValidator::validLinkUrl($url)) {
                    $errors["{$at}.link"] = [
                        'Use a link starting with https://, mailto:, tel: or / for a page on this store.',
                    ];
                }
                $cleanLink['url'] = is_string($url) ? trim($url) : '';
            }
            $newTab = $item['new_tab'] ?? false;
            if (!is_bool($newTab)) {
                $errors["{$at}.new_tab"] = ['Choose yes or no.'];
            }
            $clean[] = [
                'label' => is_string($label) ? trim($label) : '',
                'link' => $cleanLink,
                'new_tab' => $newTab === true,
                'children' => $this->validateItems(
                    $item['children'] ?? [],
                    "{$at}.children",
                    $depth + 1,
                    $maxDepth,
                    $exists,
                    $errors,
                    $count,
                    $sourceCount,
                ),
            ];
        }

        return $clean;
    }

    /**
     * @param int $menuId Menu.
     * @param int|null $parentId Parent.
     * @param list<array<string, mixed>> $items Clean items.
     * @return void
     */
    private function insertItems(int $menuId, ?int $parentId, array $items): void
    {
        $table = self::items();
        $pageIds = TableRegistry::getTableLocator()->get('Pages')
            ->find('list', keyField: 'uuid', valueField: 'id')
            ->toArray();
        foreach ($items as $position => $item) {
            $link = $item['link'];
            $row = $table->saveOrFail($table->newEntity([
                'menu_id' => $menuId,
                'parent_id' => $parentId,
                'position' => $position,
                'label' => $item['label'],
                'link_kind' => $link['kind'],
                'source' => $link['source'] ?? null,
                'page_id' => $link['kind'] === 'page' ? ($pageIds[$link['page']] ?? null) : null,
                'url' => $link['url'] ?? null,
                'new_tab' => $item['new_tab'],
            ], ['accessibleFields' => ['*' => true]]));
            if ($item['children'] !== []) {
                $this->insertItems($menuId, (int)$row->get('id'), $item['children']);
            }
        }
    }

    /**
     * @param string $location Location.
     * @return array{name: string, max_depth: int|null}
     */
    private function location(string $location): array
    {
        $definition = self::LOCATIONS[$location] ?? null;
        if ($definition === null) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Menu not found.', 404);
        }

        return $definition;
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function menus(): Table
    {
        return TableRegistry::getTableLocator()->get('Menus');
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function items(): Table
    {
        return TableRegistry::getTableLocator()->get('MenuItems');
    }
}
