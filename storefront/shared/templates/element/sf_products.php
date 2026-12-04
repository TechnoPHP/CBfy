<?php
/**
 * Product area of the home page.
 *
 * Products arrive in Phase 07. Until then, previews (and only previews) show clearly labelled
 * sample products so admins can judge a layout + theme; the public storefront shows nothing here.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 * @var bool $sample
 * @var array<string, mixed> $store
 */
if (!$sample) {
    return;
}
$r = $settings['responsive'] ?? [];
$cols = sprintf(
    'row-cols-%d row-cols-md-%d row-cols-lg-%d',
    (int)($r['products_phone'] ?? 2),
    (int)($r['products_tablet'] ?? 3),
    (int)($r['products_desktop'] ?? 4),
);
$items = [
    ['Everyday canvas tote', 1299, 'New'],
    ['Linen cushion cover', 849, null],
    ['Ceramic pour-over set', 2450, 'Sale'],
    ['Organic cotton throw', 3199, null],
    ['Brass desk lamp', 4599, null],
    ['Handwoven basket', 1150, 'New'],
];
$formatter = class_exists(NumberFormatter::class)
    ? new NumberFormatter((string)$store['locale'], NumberFormatter::CURRENCY)
    : null;
?>
<section class="sf-section" aria-labelledby="sf-products-title">
    <div class="sf-container">
        <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-4">
            <h2 class="h3 mb-0" id="sf-products-title">Featured products</h2>
            <span class="sf-sample-label">Sample content, preview only</span>
        </div>
        <div class="row g-4 <?= h($cols) ?>">
<?php foreach ($items as [$name, $price, $badge]) : ?>
            <div class="col">
                <article class="sf-card">
                    <div class="sf-card-image" role="img" aria-label="Sample product image"></div>
                    <div class="sf-card-body">
<?php if ($badge !== null) : ?>
                        <span class="sf-badge mb-2"><?= h($badge) ?></span>
<?php endif; ?>
                        <h3 class="h6 mb-1"><?= h($name) ?></h3>
                        <p class="sf-price mb-0"><?= h($formatter !== null ? (string)$formatter->formatCurrency($price, (string)$store['currency']) : $store['currency'] . ' ' . $price) ?></p>
                    </div>
                </article>
            </div>
<?php endforeach; ?>
        </div>
    </div>
</section>
<section class="sf-section pt-0">
    <div class="sf-container">
        <div class="row g-4 align-items-center">
            <div class="col-md-6">
                <h2 class="h3">Our story</h2>
                <p class="sf-muted">Sample text: this is where your own pages and content blocks will appear once the page builder arrives. Headings, paragraphs and links all follow the theme you choose.</p>
                <a href="/" class="btn btn-sf-outline">Read more</a>
            </div>
            <div class="col-md-6">
                <div class="sf-card p-4">
                    <p class="mb-2"><strong>Sample notice</strong></p>
                    <p class="sf-muted mb-0">Cards, borders and secondary text use the theme's surface, border and muted colors.</p>
                </div>
            </div>
        </div>
    </div>
</section>
