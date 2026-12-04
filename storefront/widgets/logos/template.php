<?php
/**
 * Widget "Logos" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$cols = (int)$s['columns'];
$items = array_values(array_filter($s['items'], fn(array $i): bool => $i['image'] !== null || $sample));
if ($items === []) {
    return;
}
?>
<div class="sf-logos<?= $s['grayscale'] ? ' sf-grayscale' : '' ?>">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading h5 text-center sf-muted mb-4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <ul class="row row-cols-2 row-cols-md-3 row-cols-lg-<?= $cols ?> g-4 align-items-center list-unstyled mb-0">
<?php foreach ($items as $item) :
    $content = $item['image'] !== null
        ? sprintf('<img src="%s" alt="%s" loading="lazy" decoding="async" class="sf-logo-img">', h($item['image']['url']), h($item['name']))
        : '<span class="sf-placeholder sf-logo-placeholder"><span>' . h($item['name']) . '</span></span>';
    ?>
        <li class="col text-center">
<?php if ($item['link'] !== null) : ?>
            <a href="<?= h($item['link']['href']) ?>"<?= $item['link']['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= $content ?></a>
<?php else : ?>
            <?= $content ?>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
</div>
