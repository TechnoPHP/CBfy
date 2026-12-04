<?php
/**
 * Minimal header: centred logo, quiet navigation underneath.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$sticky = !empty($settings['header']['sticky']);
$style = $settings['navigation']['style'] ?? 'uppercase';
?>
<header class="sf-header<?= $sticky ? ' sf-sticky' : '' ?> sf-nav-<?= h($style) ?>">
    <div class="sf-container sf-header-main position-relative">
        <?= $this->element('sf_brand') ?>
        <div class="position-absolute top-50 end-0 translate-middle-y pe-3">
            <?= $this->element('sf_menu_toggle') ?>
        </div>
    </div>
    <nav class="sf-nav d-none d-lg-block pb-2" aria-label="Main">
        <ul class="nav justify-content-center">
            <?= $this->element('sf_nav_links', ['linkClass' => 'nav-link']) ?>
        </ul>
    </nav>
    <?= $this->element('sf_mobile_menu') ?>
</header>
