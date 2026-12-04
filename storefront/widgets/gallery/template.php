<?php
/**
 * Widget "Gallery" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$images = $s['images'];
if ($images === []) {
    if ($sample) {
        echo '<div class="sf-placeholder sf-ratio-landscape"><span>Choose pictures for the gallery</span></div>';
    }

    return;
}
$cols = (int)$s['columns'];
$gap = ['none' => 'g-0', 's' => 'g-2', 'm' => 'g-3'][$s['gap']] ?? 'g-2';
$shape = $s['shape'] === 'original' ? '' : ' sf-crop sf-ratio-' . $s['shape'];
?>
<div class="row row-cols-2 row-cols-md-<?= min(3, $cols) ?> row-cols-lg-<?= $cols ?> <?= $gap ?> sf-gallery">
<?php foreach ($images as $image) :
    $img = sprintf('<img src="%s" alt="%s" width="%d" height="%d" loading="lazy" decoding="async" class="w-100 sf-img">',
        h($image['url']), h($image['alt']), $image['width'], $image['height']);
    ?>
    <div class="col">
        <div class="<?= h(trim('sf-gallery-item' . $shape)) ?>">
<?php if ($s['open_full']) : ?>
            <a href="<?= h($image['url']) ?>" target="_blank" rel="noopener"><?= $img ?></a>
<?php else : ?>
            <?= $img ?>
<?php endif; ?>
        </div>
    </div>
<?php endforeach; ?>
</div>
