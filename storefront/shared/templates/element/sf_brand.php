<?php
/**
 * Logo image (uploaded) or the store name as text.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var string|null $logoUrl
 */
?>
<a class="sf-brand" href="/" aria-label="<?= h($store['name']) ?>, home">
<?php if (!empty($logoUrl)) : ?>
    <img src="<?= h($logoUrl) ?>" alt="<?= h($store['name']) ?>">
<?php else : ?>
    <span><?= h($store['name']) ?></span>
<?php endif; ?>
</a>
