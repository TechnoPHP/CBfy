<?php
/**
 * Classic header: logo left, contact right, navigation bar underneath.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var array<string, array<string, mixed>> $settings
 * @var bool $landing Landing-page template (Phase 06): no menus.
 */
$nav = $settings['navigation'] ?? [];
$sticky = !empty($settings['header']['sticky']);
$align = ($nav['alignment'] ?? 'start') === 'center' ? 'justify-content-center' : '';
?>
<header class="sf-header<?= $sticky ? ' sf-sticky' : '' ?> sf-nav-<?= h($nav['style'] ?? 'bar') ?>">
    <div class="sf-container sf-header-main d-flex align-items-center justify-content-between gap-3">
        <?= $this->element('sf_brand') ?>
        <div class="d-none d-md-block text-end small">
<?php if ($store['support_phone'] !== '' || $store['contact_phone'] !== '') : ?>
            <span>Need help? <?= h($store['support_phone'] !== '' ? $store['support_phone'] : $store['contact_phone']) ?></span>
<?php endif; ?>
        </div>
<?php if (empty($landing)) : ?>
        <?= $this->element('sf_menu_toggle') ?>
<?php endif; ?>
    </div>
<?php if (empty($landing)) : ?>
    <nav class="sf-nav sf-has-mega d-none d-lg-block" aria-label="Main">
        <ul class="nav sf-container <?= $align ?>">
            <?= $this->element('sf_nav_links', ['linkClass' => 'nav-link']) ?>
        </ul>
    </nav>
    <?= $this->element('sf_mobile_menu') ?>
<?php endif; ?>
</header>
