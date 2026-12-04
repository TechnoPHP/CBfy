<?php
/**
 * Widget "Image with text" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$image = $s['image'];
// Without an image (and outside previews) the text uses the whole width.
$showImage = $image !== null || $sample;
$imageCol = $s['image_width'] === 'third' ? 'col-md-4' : 'col-md-6';
$textCol = !$showImage ? 'col-12' : ($s['image_width'] === 'third' ? 'col-md-8' : 'col-md-6');
$order = $s['image_position'] === 'end' ? ' order-md-2' : '';
$link = $s['button_link'];
?>
<div class="row g-4 align-items-center sf-image-text">
<?php if ($showImage) : ?>
    <div class="<?= $imageCol . $order ?>">
<?php if ($image !== null) : ?>
        <img src="<?= h($image['url']) ?>" alt="<?= h($image['alt']) ?>" width="<?= $image['width'] ?>" height="<?= $image['height'] ?>"
            loading="lazy" decoding="async" class="w-100 sf-img sf-rounded">
<?php elseif ($sample) : ?>
        <div class="sf-placeholder sf-ratio-landscape"><span>Choose an image</span></div>
<?php endif; ?>
    </div>
<?php endif; ?>
    <div class="<?= $textCol ?>">
<?php if ($s['heading'] !== '') : ?>
        <h2 class="sf-heading"><?= h($s['heading']) ?></h2>
<?php endif; ?>
        <div class="sf-richtext"><?= $s['text'] ?></div>
<?php if ($s['button_label'] !== '' && $link !== null) : ?>
        <a class="btn btn-sf-primary mt-2" href="<?= h($link['href']) ?>"<?= $link['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= h($s['button_label']) ?></a>
<?php endif; ?>
    </div>
</div>
