<?php
/**
 * Widget "Category carousel" (Phase 06). Variables (renderer contract, PageRenderer):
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
?>
<div class="sf-categories">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading mb-4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <ul class="sf-scroller sf-per-<?= (int)$s['per_view'] ?> list-unstyled mb-0" tabindex="0" aria-label="<?= h($s['heading'] !== '' ? $s['heading'] : 'Categories') ?>">
<?php foreach ($items as $item) : ?>
        <li class="sf-scroller-item"><?= $this->element('widget_category_card', ['item' => $item, 'showImage' => $s['show_image']]) ?></li>
<?php endforeach; ?>
    </ul>
</div>
