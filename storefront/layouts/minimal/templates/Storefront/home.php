<?php
/**
 * Minimal home page: split hero (text beside an image area), then the product area.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$hero = $settings['hero'] ?? [];
$imageFirst = ($hero['image_side'] ?? 'end') === 'start';
?>
<?php if (!empty($hero['enabled'])) : ?>
<section class="sf-hero">
    <div class="sf-container">
        <div class="row g-5 align-items-center<?= $imageFirst ? ' flex-md-row-reverse' : '' ?>">
            <div class="col-md-6">
                <h1><?= h($hero['heading'] ?? '') ?></h1>
<?php if (trim((string)($hero['text'] ?? '')) !== '') : ?>
                <p class="mt-3"><?= nl2br(h($hero['text'])) ?></p>
<?php endif; ?>
<?php if (trim((string)($hero['button_label'] ?? '')) !== '') : ?>
                <a class="btn btn-sf-primary mt-2" href="<?= h($hero['button_link'] !== '' ? $hero['button_link'] : '/') ?>"><?= h($hero['button_label']) ?></a>
<?php endif; ?>
            </div>
            <div class="col-md-6">
                <div class="sf-hero-image" role="img" aria-label="Hero image area"></div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
<?= $this->element('sf_products') ?>
