<?php
/**
 * Footer menu (Phase 06): top-level items with sub-items become columns (heading + links);
 * single links are listed together in a first column. Nothing when the store has no footer menu.
 *
 * @var \App\View\StorefrontView $this
 * @var list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}> $footerMenu
 */
if ($footerMenu === []) {
    return;
}
$target = fn(array $item): string => !empty($item['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
$singles = array_values(array_filter($footerMenu, fn(array $i): bool => $i['children'] === []));
$groups = array_values(array_filter($footerMenu, fn(array $i): bool => $i['children'] !== []));
?>
<nav class="sf-footer-menu" aria-label="Footer">
    <div class="row g-4">
<?php if ($singles !== []) : ?>
        <div class="col-6 col-md-3">
            <ul class="list-unstyled mb-0">
<?php foreach ($singles as $item) : ?>
                <li><a href="<?= h($item['href']) ?>"<?= $target($item) ?>><?= h($item['label']) ?></a></li>
<?php endforeach; ?>
            </ul>
        </div>
<?php endif; ?>
<?php foreach ($groups as $group) : ?>
        <div class="col-6 col-md-3">
            <h2><a href="<?= h($group['href']) ?>"<?= $target($group) ?>><?= h($group['label']) ?></a></h2>
            <ul class="list-unstyled mb-0">
<?php foreach ($group['children'] as $item) : ?>
                <li><a href="<?= h($item['href']) ?>"<?= $target($item) ?>><?= h($item['label']) ?></a></li>
<?php endforeach; ?>
            </ul>
        </div>
<?php endforeach; ?>
    </div>
</nav>
