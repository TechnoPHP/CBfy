<?php
/**
 * One category card (category grid / carousel widgets, Phase 06).
 *
 * @var \App\View\StorefrontView $this
 * @var array{name: string, url: string, image: array{url: string, alt: string}|null} $item
 * @var bool $showImage
 */
?>
<a class="sf-card sf-category-card d-block h-100 text-decoration-none" href="<?= h($item['url']) ?>">
<?php if ($showImage) : ?>
<?php if ($item['image'] !== null) : ?>
    <img src="<?= h($item['image']['url']) ?>" alt="" loading="lazy" decoding="async" class="sf-category-img">
<?php else : ?>
    <span class="sf-category-img sf-placeholder d-block" aria-hidden="true"></span>
<?php endif; ?>
<?php endif; ?>
    <span class="d-block p-3 fw-semibold"><?= h($item['name']) ?></span>
</a>
