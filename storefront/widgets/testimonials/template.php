<?php
/**
 * Widget "Testimonials" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
$cols = (int)$s['columns'];
$scroll = $s['display'] === 'scroll';
?>
<div class="sf-testimonials">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading text-center mb-4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <div class="<?= $scroll ? 'sf-scroller' : 'row g-4 row-cols-1 row-cols-md-2 row-cols-lg-' . $cols ?>"<?= $scroll ? ' tabindex="0" role="region" aria-label="' . h($s['heading'] !== '' ? $s['heading'] : 'Testimonials') . '"' : '' ?>>
<?php foreach ($s['items'] as $item) : ?>
        <div class="<?= $scroll ? 'sf-scroller-item' : 'col' ?>">
            <figure class="sf-card sf-testimonial h-100 mb-0">
<?php if ($item['rating'] > 0) : ?>
                <div class="sf-stars" role="img" aria-label="<?= (int)$item['rating'] ?> out of 5 stars"><?= str_repeat('&#9733;', (int)$item['rating']) . str_repeat('&#9734;', 5 - (int)$item['rating']) ?></div>
<?php endif; ?>
                <blockquote class="mb-3"><p class="mb-0"><?= nl2br(h($item['quote'])) ?></p></blockquote>
                <figcaption class="d-flex align-items-center gap-2">
<?php if ($item['photo'] !== null) : ?>
                    <img src="<?= h($item['photo']['url']) ?>" alt="" width="40" height="40" loading="lazy" class="sf-avatar">
<?php endif; ?>
                    <span><strong><?= h($item['name']) ?></strong><?php if ($item['role'] !== '') : ?><br><span class="sf-muted small"><?= h($item['role']) ?></span><?php endif; ?></span>
                </figcaption>
            </figure>
        </div>
<?php endforeach; ?>
    </div>
</div>
