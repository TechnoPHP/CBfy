<?php
/**
 * Widget "Divider" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
?>
<hr class="sf-divider sf-divider-<?= h($s['style']) ?> sf-divider-<?= h($s['width']) ?> sf-border-<?= h($s['color']) ?>">
