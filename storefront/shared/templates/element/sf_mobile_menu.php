<?php
/**
 * Mobile menu: slide-in panel (offcanvas) or drop-down (collapse), per layout setting
 * responsive.mobile_menu. Hidden from large screens by the caller's markup.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 * @var list<array{label: string, url: string}> $navigation
 * @var string $currentPath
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
        <ul class="nav flex-column">
            <?= $this->element('sf_nav_links', ['linkClass' => 'nav-link px-0']) ?>
        </ul>
    </div>
</div>
<?php else : ?>
<div class="collapse d-lg-none border-top" id="sf-mobile-menu">
    <ul class="nav flex-column sf-container py-2">
        <?= $this->element('sf_nav_links', ['linkClass' => 'nav-link px-0']) ?>
    </ul>
</div>
<?php endif; ?>
