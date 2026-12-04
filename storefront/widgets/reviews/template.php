<?php
/**
 * Widget "Product reviews" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// Reviews arrive with a later phase (CatalogFeed::reviews). Until then: samples in previews only.
$items = $data['items'] ?? [];
if ($items === [] && $sample) {
    $items = [
        ['author' => 'Sample customer', 'rating' => 5, 'text' => 'Sample review: great quality and quick delivery.', 'product' => 'Sample product', 'url' => '#'],
        ['author' => 'Sample customer', 'rating' => 4, 'text' => 'Sample review: lovely, would buy again.', 'product' => 'Sample product', 'url' => '#'],
        ['author' => 'Sample customer', 'rating' => 5, 'text' => 'Sample review: exactly as described.', 'product' => 'Sample product', 'url' => '#'],
    ];
}
if ($items === []) {
    return;
}
$scroll = $s['display'] === 'scroll';
?>
<div class="sf-reviews">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading mb-4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <div class="<?= $scroll ? 'sf-scroller' : 'row g-4 row-cols-1 row-cols-md-3' ?>"<?= $scroll ? ' tabindex="0"' : '' ?>>
<?php foreach ($items as $item) : ?>
        <div class="<?= $scroll ? 'sf-scroller-item' : 'col' ?>">
            <figure class="sf-card sf-testimonial h-100 mb-0">
                <div class="sf-stars" role="img" aria-label="<?= (int)$item['rating'] ?> out of 5 stars"><?= str_repeat('&#9733;', (int)$item['rating']) . str_repeat('&#9734;', 5 - (int)$item['rating']) ?></div>
                <blockquote class="mb-2"><p class="mb-0"><?= h($item['text']) ?></p></blockquote>
                <figcaption class="small"><strong><?= h($item['author']) ?></strong> on <a href="<?= h($item['url']) ?>"><?= h($item['product']) ?></a></figcaption>
            </figure>
        </div>
<?php endforeach; ?>
    </div>
</div>
