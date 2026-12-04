<?php
/**
 * Widget "Category grid" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// Categories arrive in Phase 07 (CatalogFeed). Until then: labelled samples in previews only.
$items = $data['items'] ?? [];
if ($items === [] && $sample) {
    $items = array_map(fn(string $n): array => ['name' => 'Sample: ' . $n, 'url' => '#', 'image' => null],
        array_slice(['Clothing', 'Footwear', 'Accessories', 'Home', 'Beauty', 'Gifts'], 0, (int)$s['count']));
}
if ($items === []) {
    return;
}
$cols = (int)$s['columns'];
?>
<div class="sf-categories">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading mb-4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <ul class="row row-cols-2 row-cols-md-3 row-cols-lg-<?= $cols ?> g-3 list-unstyled mb-0">
<?php foreach ($items as $item) : ?>
        <li class="col"><?= $this->element('widget_category_card', ['item' => $item, 'showImage' => $s['show_image']]) ?></li>
<?php endforeach; ?>
    </ul>
</div>
