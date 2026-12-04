<?php
/**
 * Mobile menu: slide-in panel (offcanvas) or drop-down (collapse), per layout setting
 * responsive.mobile_menu. Hidden from large screens by the caller's markup. Since Phase 06 both
 * contain the level-by-level drill-down of the main menu (sf_drill_menu).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$mode = ($settings['responsive']['mobile_menu'] ?? 'drawer') === 'dropdown' ? 'dropdown' : 'drawer';
?>
<?php if ($mode === 'drawer') : ?>
<div class="offcanvas offcanvas-start sf-drawer" tabindex="-1" id="sf-mobile-menu" aria-labelledby="sf-mobile-menu-title">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title h5" id="sf-mobile-menu-title">Menu</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body">
        <?= $this->element('sf_drill_menu') ?>
    </div>
</div>
<?php else : ?>
<div class="collapse d-lg-none border-top" id="sf-mobile-menu">
    <div class="sf-container py-2">
        <?= $this->element('sf_drill_menu') ?>
    </div>
</div>
<?php endif; ?>
