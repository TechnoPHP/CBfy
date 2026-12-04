<?php
/**
 * Minimal header: centred logo, quiet navigation underneath.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 * @var bool $landing Landing-page template (Phase 06): no menus.
 */
$sticky = !empty($settings['header']['sticky']);
$style = $settings['navigation']['style'] ?? 'uppercase';
?>
<header class="sf-header<?= $sticky ? ' sf-sticky' : '' ?> sf-nav-<?= h($style) ?>">
    <div class="sf-container sf-header-main position-relative">
        <?= $this->element('sf_brand') ?>
<?php if (empty($landing)) : ?>
        <div class="position-absolute top-50 end-0 translate-middle-y pe-3">
            <?= $this->element('sf_menu_toggle') ?>
        </div>
<?php endif; ?>
    </div>
<?php if (empty($landing)) : ?>
    <nav class="sf-nav sf-has-mega d-none d-lg-block pb-2" aria-label="Main">
        <ul class="nav justify-content-center">
            <?= $this->element('sf_nav_links', ['linkClass' => 'nav-link']) ?>
        </ul>
    </nav>
    <?= $this->element('sf_mobile_menu') ?>
<?php endif; ?>
</header>
