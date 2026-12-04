<?php
/**
 * Product cards for the product widgets (Phase 06). Real products come from CatalogFeed (Phase 07);
 * until then previews (and only previews) show clearly labelled sample products.
 *
 * @var \App\View\StorefrontView $this
 * @var string $heading
 * @var list<array{name: string, url: string, price: string, image: array{url: string, alt: string}|null, badge: string|null}> $items
 * @var int $count
 * @var int $columns
 * @var bool $showButton
 * @var bool $scroll
 * @var bool $sample
 */
$isSample = false;
if ($items === [] && $sample) {
    $isSample = true;
    $names = ['Everyday canvas tote', 'Linen cushion cover', 'Ceramic pour-over set', 'Organic cotton throw',
        'Brass desk lamp', 'Handwoven basket', 'Stoneware mug', 'Wool blanket'];
    $items = [];
    foreach (array_slice($names, 0, max(1, min(8, $count))) as $i => $name) {
        $items[] = ['name' => $name, 'url' => '#', 'price' => 'Sample price', 'image' => null, 'badge' => $i === 0 ? 'New' : null];
    }
}
if ($items === []) {
    return;
}
?>
<div class="sf-products-widget">
<?php if ($heading !== '') : ?>
    <div class="d-flex align-items-center gap-2 mb-4">
        <h2 class="sf-heading mb-0"><?= h($heading) ?></h2>
<?php if ($isSample) : ?>
        <span class="sf-sample-label">Sample products (preview only)</span>
<?php endif; ?>
    </div>
<?php endif; ?>
    <ul class="<?= $scroll ? 'sf-scroller sf-per-' . $columns : 'row g-3 row-cols-2 row-cols-md-3 row-cols-lg-' . $columns ?> list-unstyled mb-0"<?= $scroll ? ' tabindex="0" aria-label="' . h($heading !== '' ? $heading : 'Products') . '"' : '' ?>>
<?php foreach ($items as $item) : ?>
        <li class="<?= $scroll ? 'sf-scroller-item' : 'col' ?>">
            <article class="sf-card sf-product-card h-100">
<?php if ($item['image'] !== null) : ?>
                <img src="<?= h($item['image']['url']) ?>" alt="<?= h($item['image']['alt']) ?>" loading="lazy" decoding="async" class="sf-product-img">
<?php else : ?>
                <div class="sf-product-img sf-placeholder" aria-hidden="true"></div>
<?php endif; ?>
                <div class="p-3">
<?php if ($item['badge'] !== null) : ?>
                    <span class="sf-badge mb-1"><?= h($item['badge']) ?></span>
<?php endif; ?>
                    <h3 class="h6 mb-1"><a class="stretched-link" href="<?= h($item['url']) ?>"><?= h($item['name']) ?></a></h3>
                    <p class="mb-0 sf-muted"><?= h($item['price']) ?></p>
<?php if ($showButton && !$isSample) : ?>
                    <span class="btn btn-sf-primary btn-sm mt-2">View</span>
<?php endif; ?>
                </div>
            </article>
        </li>
<?php endforeach; ?>
    </ul>
</div>
