<?php
/**
 * Minimal footer: one row (name and text, address if enabled, social links).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var array<string, array<string, mixed>> $settings
 */
$footer = $settings['footer'] ?? [];
?>
<footer class="sf-footer">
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
