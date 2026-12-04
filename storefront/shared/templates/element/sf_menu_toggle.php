<?php
/**
 * Button that opens the mobile menu.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$drawer = ($settings['responsive']['mobile_menu'] ?? 'drawer') !== 'dropdown';
?>
<button class="btn sf-menu-toggle d-lg-none" type="button"
    data-bs-toggle="<?= $drawer ? 'offcanvas' : 'collapse' ?>" data-bs-target="#sf-mobile-menu"
    aria-controls="sf-mobile-menu" aria-expanded="false" aria-label="Open menu">
    <span aria-hidden="true">&#9776;</span> <span class="visually-hidden">Menu</span>
</button>
