<?php
/**
 * Widget "FAQ" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// Native <details>/<summary>: opens and closes without JavaScript, keyboard accessible.
// Answers were cleaned by HTMLPurifier when saved.
?>
<div class="sf-faq">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading mb-3"><?= h($s['heading']) ?></h2>
<?php endif; ?>
<?php foreach ($s['items'] as $i => $item) : ?>
    <details class="sf-faq-item"<?= $i === 0 && $s['first_open'] ? ' open' : '' ?>>
        <summary><?= h($item['question']) ?></summary>
        <div class="sf-richtext sf-faq-answer"><?= $item['answer'] ?></div>
    </details>
<?php endforeach; ?>
</div>
