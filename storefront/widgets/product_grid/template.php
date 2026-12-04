<?php
/**
 * Widget "Product grid" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// Products arrive in Phase 07 (CatalogFeed). Until then: labelled samples in previews, nothing publicly
// (the renderer skips this widget on the public storefront).
echo $this->element('widget_products', [
    'heading' => $s['heading'],
    'items' => $data['items'] ?? [],
    'count' => $s['products']['count'],
    'columns' => (int)$s['columns'],
    'showButton' => $s['show_button'],
    'scroll' => false,
]);
