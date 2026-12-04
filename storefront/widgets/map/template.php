<?php
/**
 * Widget "Map" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// The primary location from Settings → Locations; the map only when Google Maps is enabled with
// "Show a map on the storefront" (its browser key is public by design; frame-src allows Google).
$location = $data['location'] ?? null;
if ($location === null) {
    if ($sample) {
        echo '<div class="sf-placeholder"><span>Add your primary location in Settings → Locations</span></div>';
    }

    return;
}
$destination = (string)$data['destination'];
$key = $data['map_key'];
$heights = ['s' => 'sf-map-s', 'm' => 'sf-map-m', 'l' => 'sf-map-l'];
?>
<div class="sf-map-widget">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <div class="row g-4">
<?php if ($key !== null) : ?>
        <div class="<?= $s['show_address'] ? 'col-md-8' : 'col-12' ?>">
            <iframe class="sf-map <?= $heights[$s['height']] ?? 'sf-map-m' ?>" title="Map: <?= h($location['label']) ?>" loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                src="https://www.google.com/maps/embed/v1/place?key=<?= h(rawurlencode($key)) ?>&amp;q=<?= h(rawurlencode($destination)) ?>"></iframe>
        </div>
<?php endif; ?>
<?php if ($s['show_address'] || $key === null) : ?>
        <div class="<?= $key !== null ? 'col-md-4' : 'col-12' ?>">
            <address class="mb-2">
                <strong><?= h($location['label']) ?></strong><br>
                <?= h($location['line1']) ?><br>
<?php if (!empty($location['line2'])) : ?>
                <?= h($location['line2']) ?><br>
<?php endif; ?>
                <?= h(trim($location['city'] . ' ' . ($location['postal_code'] ?? ''))) ?><br>
                <?= h($location['country_name']) ?>
            </address>
            <a href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= h(rawurlencode($destination)) ?>" target="_blank" rel="noopener noreferrer">Get directions</a>
        </div>
<?php endif; ?>
    </div>
</div>
