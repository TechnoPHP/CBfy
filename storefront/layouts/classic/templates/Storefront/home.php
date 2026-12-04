<?php
/**
 * Classic home page: full-width hero, then the product area (sample in previews; Phase 07 products).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$hero = $settings['hero'] ?? [];
?>
<?php if (!empty($hero['enabled'])) : ?>
<section class="sf-hero<?= ($hero['alignment'] ?? 'start') === 'center' ? ' text-center' : '' ?>">
    <div class="sf-container">
        <h1><?= h($hero['heading'] ?? '') ?></h1>
<?php if (trim((string)($hero['text'] ?? '')) !== '') : ?>
        <p class="mt-3"><?= nl2br(h($hero['text'])) ?></p>
<?php endif; ?>
<?php if (trim((string)($hero['button_label'] ?? '')) !== '') : ?>
        <a class="btn btn-sf-primary btn-lg mt-3" href="<?= h($hero['button_link'] !== '' ? $hero['button_link'] : '/') ?>"><?= h($hero['button_label']) ?></a>
<?php endif; ?>
    </div>
</section>
<?php endif; ?>
<?= $this->element('sf_products') ?>
