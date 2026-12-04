<?php
/**
 * Classic footer: three columns (about, contact/address, follow us).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var array<string, array<string, mixed>> $settings
 * @var bool $landing Landing-page template (Phase 06): no footer menu.
 */
$footer = $settings['footer'] ?? [];
?>
<footer class="sf-footer">
    <div class="sf-container">
        <div class="row g-4">
            <div class="col-md-4">
                <h2><?= h($store['name']) ?></h2>
<?php if (trim((string)($footer['text'] ?? '')) !== '') : ?>
                <p class="mb-0"><?= nl2br(h($footer['text'])) ?></p>
<?php endif; ?>
            </div>
            <div class="col-md-4">
                <h2>Contact</h2>
                <?= $this->element('sf_address', ['footerLocations' => !empty($footer['show_address']) ? $footerLocations : []]) ?>
            </div>
            <div class="col-md-4">
<?php if (!empty($footer['social_links'])) : ?>
                <h2>Follow us</h2>
                <?= $this->element('sf_social') ?>
<?php endif; ?>
            </div>
        </div>
<?php if (empty($landing)) : ?>
        <div class="mt-4"><?= $this->element('sf_footer_menu') ?></div>
<?php endif; ?>
        <p class="small mt-4 mb-0">&copy; <?= date('Y') ?> <?= h($store['name']) ?></p>
    </div>
</footer>
