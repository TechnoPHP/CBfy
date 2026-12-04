<?php
/**
 * Navigation links. Phase 05 has only Home; Phase 06 menus replace $navigation.
 *
 * @var \App\View\StorefrontView $this
 * @var list<array{label: string, url: string}> $navigation
 * @var string $currentPath
 * @var string $linkClass
 */
foreach ($navigation as $item) :
    $active = $item['url'] === $currentPath;
    ?>
    <li class="nav-item">
        <a class="<?= h($linkClass) ?><?= $active ? ' active' : '' ?>" href="<?= h($item['url']) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= h($item['label']) ?></a>
    </li>
<?php endforeach; ?>
