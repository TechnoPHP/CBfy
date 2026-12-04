<?php
/**
 * Bar shown only to signed-in store admins: preview / maintenance notice (Phase 05).
 * Customers never see it (the controller sets $adminBar only for staff).
 *
 * @var \App\View\StorefrontView $this
 * @var array{text: string, link?: string|null, link_label?: string|null}|null $adminBar
 */
if (empty($adminBar)) {
    return;
}
?>
<div class="sf-admin-bar" role="status">
    <span><?= h($adminBar['text']) ?></span>
<?php if (!empty($adminBar['link'])) : ?>
    <a href="<?= h($adminBar['link']) ?>"><?= h($adminBar['link_label'] ?? 'Back to the editor') ?></a>
<?php endif; ?>
</div>
