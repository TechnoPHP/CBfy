<?php
/**
 * Widget "Video" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// Only a YouTube/Vimeo id reaches here; the embed URL is built by App\Cms\VideoUrl.
$video = $s['url'];
if ($video === null) {
    if ($sample) {
        echo '<div class="sf-placeholder sf-ratio-16x9"><span>Add a YouTube or Vimeo link</span></div>';
    }

    return;
}
$ratio = ['16x9' => 'ratio-16x9', '4x3' => 'ratio-4x3', '1x1' => 'ratio-1x1', '9x16' => 'sf-ratio-9x16'][$s['ratio']] ?? 'ratio-16x9';
?>
<div class="ratio <?= $ratio ?> sf-video">
    <iframe src="<?= h($video['embed']) ?>" title="<?= h($s['title']) ?>" loading="lazy"
        allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen
        referrerpolicy="strict-origin-when-cross-origin"></iframe>
</div>
