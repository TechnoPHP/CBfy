<?php
/**
 * Desktop main menu (Phase 06, CR-03 / P6-D16): top-level links in the header bar; an item with
 * sub-items opens a MEGA MENU panel: level 2 as column headings, level 3 and deeper as indented
 * lists. The toggle is a real button (aria-expanded); without JavaScript the top-level links
 * still work (the panels stay closed).
 *
 * @var \App\View\StorefrontView $this
 * @var list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}> $navigation
 * @var string $currentPath
 * @var string $linkClass
 */
$target = fn(array $item): string => !empty($item['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
$nested = function (array $items) use (&$nested, $target): string {
    if ($items === []) {
        return '';
    }
    $html = '<ul class="sf-mega-list">';
    foreach ($items as $item) {
        $html .= '<li><a href="' . h($item['href']) . '"' . $target($item) . '>' . h($item['label']) . '</a>'
            . $nested($item['children']) . '</li>';
    }

    return $html . '</ul>';
};
foreach ($navigation as $i => $item) :
    $active = $item['href'] === $currentPath;
    $panel = 'sf-mega-' . $i;
    $hasChildren = $item['children'] !== [];
    ?>
    <li class="nav-item<?= $hasChildren ? ' sf-mega-item' : '' ?>">
        <a class="<?= h($linkClass) ?><?= $active ? ' active' : '' ?>" href="<?= h($item['href']) ?>"<?= $active ? ' aria-current="page"' : '' ?><?= $target($item) ?>><?= h($item['label']) ?></a>
<?php if ($hasChildren) : ?>
        <button type="button" class="sf-mega-toggle" aria-expanded="false" aria-controls="<?= h($panel) ?>">
            <span aria-hidden="true">&#9662;</span><span class="visually-hidden">Show the <?= h($item['label']) ?> menu</span>
        </button>
        <div class="sf-mega" id="<?= h($panel) ?>" hidden>
            <div class="sf-container">
                <div class="sf-mega-grid">
<?php foreach ($item['children'] as $child) : ?>
                    <div class="sf-mega-col">
                        <a class="sf-mega-heading" href="<?= h($child['href']) ?>"<?= $target($child) ?>><?= h($child['label']) ?></a>
                        <?= $nested($child['children']) ?>
                    </div>
<?php endforeach; ?>
                </div>
<?php if ($item['href'] !== '#') : ?>
                <a class="sf-mega-all" href="<?= h($item['href']) ?>">View all: <?= h($item['label']) ?></a>
<?php endif; ?>
            </div>
        </div>
<?php endif; ?>
    </li>
<?php endforeach; ?>
