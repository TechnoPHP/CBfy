<?php
/**
 * Widget "Button" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$link = $s['link'];
$style = ['primary' => 'btn btn-sf-primary', 'secondary' => 'btn btn-sf-secondary', 'outline' => 'btn btn-sf-outline', 'link' => 'sf-text-link'][$s['style']] ?? 'btn btn-sf-primary';
$size = $s['style'] === 'link' ? '' : (['sm' => ' btn-sm', 'md' => '', 'lg' => ' btn-lg'][$s['size']] ?? '');
$align = ['start' => 'text-start', 'center' => 'text-center', 'end' => 'text-end'][$s['align']] ?? 'text-start';
$classes = $style . $size . ($s['full_width'] && $s['style'] !== 'link' ? ' w-100' : '');
?>
<div class="<?= $align ?>">
<?php if ($link !== null) : ?>
    <a class="<?= h($classes) ?>" href="<?= h($link['href']) ?>"<?= $link['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= h($s['label']) ?></a>
<?php else : ?>
    <span class="<?= h($classes) ?> disabled" aria-disabled="true"><?= h($s['label']) ?></span>
<?php endif; ?>
</div>
