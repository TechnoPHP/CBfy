<?php
/**
 * Widget "Image" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$image = $s['image'];
if ($image === null) {
    if ($sample) {
        echo '<div class="sf-placeholder sf-ratio-landscape"><span>Choose an image</span></div>';
    }

    return;
}
$alt = $s['alt'] !== '' ? $s['alt'] : $image['alt'];
$align = ['start' => '', 'center' => ' mx-auto', 'end' => ' ms-auto'][$s['align']] ?? '';
$img = sprintf(
    '<img src="%s" alt="%s" width="%d" height="%d" loading="lazy" decoding="async" class="sf-img%s%s%s">',
    h($image['url']),
    h($alt),
    $image['width'],
    $image['height'],
    $s['size'] === 'full' ? ' w-100' : '',
    $s['rounded'] ? ' sf-rounded' : '',
    $align,
);
$link = $s['link'];
?>
<figure class="sf-figure mb-0">
<?php if ($link !== null) : ?>
    <a href="<?= h($link['href']) ?>"<?= $link['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= $img ?></a>
<?php else : ?>
    <?= $img ?>
<?php endif; ?>
<?php if ($s['caption'] !== '') : ?>
    <figcaption class="sf-muted small mt-2"><?= h($s['caption']) ?></figcaption>
<?php endif; ?>
</figure>
