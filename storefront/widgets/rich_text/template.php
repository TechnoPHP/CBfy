<?php
/**
 * Widget "Text" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// $s['content'] was cleaned by HTMLPurifier (App\Cms\RichText) when it was saved: safe to print.
$align = ['start' => 'text-start', 'center' => 'text-center', 'end' => 'text-end'][$s['align']] ?? 'text-start';
?>
<div class="sf-richtext <?= $align ?><?= $s['width'] === 'narrow' ? ' sf-narrow' : '' ?>"><?= $s['content'] ?></div>
