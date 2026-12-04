<?php
/**
 * Widget "Call to action" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$link = $s['button_link'];
$center = $s['align'] === 'center';
?>
<div class="sf-cta sf-bg-<?= h($s['background']) ?><?= $center ? ' text-center' : '' ?>">
    <h2 class="sf-heading"><?= h($s['heading']) ?></h2>
<?php if ($s['text'] !== '') : ?>
    <p class="sf-cta-text<?= $center ? ' mx-auto' : '' ?>"><?= nl2br(h($s['text'])) ?></p>
<?php endif; ?>
<?php if ($link !== null && $s['button_label'] !== '') : ?>
    <a class="btn btn-lg <?= $s['background'] === 'primary' ? 'btn-sf-light' : 'btn-sf-primary' ?>" href="<?= h($link['href']) ?>"<?= $link['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= h($s['button_label']) ?></a>
<?php endif; ?>
</div>
