<?php
/**
 * Widget "Promo banner" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$link = $s['link'];
?>
<div class="sf-promo sf-bg-<?= h($s['background']) ?> <?= $s['align'] === 'center' ? 'justify-content-center text-center' : '' ?>">
    <span class="sf-promo-text"><?= h($s['text']) ?></span>
<?php if ($link !== null && $s['link_label'] !== '') : ?>
    <a class="sf-promo-link" href="<?= h($link['href']) ?>"<?= $link['external'] ? ' rel="noopener noreferrer"' : '' ?>><?= h($s['link_label']) ?></a>
<?php endif; ?>
</div>
