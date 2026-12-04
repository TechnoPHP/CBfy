<?php
/**
 * Minimal footer: one row (name and text, address if enabled, social links).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var array<string, array<string, mixed>> $settings
 * @var bool $landing Landing-page template (Phase 06): no footer menu.
 */
$footer = $settings['footer'] ?? [];
?>
<footer class="sf-footer">
<?php if (empty($landing)) : ?>
    <div class="sf-container mb-3"><?= $this->element('sf_footer_menu') ?></div>
<?php endif; ?>
    <div class="sf-container d-flex flex-column flex-md-row flex-wrap gap-3 justify-content-between align-items-md-center">
        <div>
            <strong><?= h($store['name']) ?></strong>
<?php if (trim((string)($footer['text'] ?? '')) !== '') : ?>
            <span class="ms-md-2"><?= h($footer['text']) ?></span>
<?php endif; ?>
        </div>
<?php if (!empty($footer['show_address'])) : ?>
        <div class="small"><?= $this->element('sf_address') ?></div>
<?php endif; ?>
        <?= $this->element('sf_social') ?>
        <div class="small">&copy; <?= date('Y') ?></div>
    </div>
</footer>
