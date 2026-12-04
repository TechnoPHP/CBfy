<?php
/**
 * Widget "Heading" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$level = in_array($s['level'], ['h1', 'h2', 'h3', 'h4'], true) ? $s['level'] : 'h2';
$classes = 'sf-heading text-' . ($s['align'] === 'center' ? 'center' : ($s['align'] === 'end' ? 'end' : 'start'));
if ($s['color'] !== 'text') {
    $classes .= ' sf-text-' . $s['color'];
}
?>
<<?= $level ?> class="<?= h($classes) ?>"><?= h($s['text']) ?></<?= $level ?>>
