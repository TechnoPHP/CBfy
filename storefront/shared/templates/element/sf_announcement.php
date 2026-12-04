<?php
/**
 * Announcement bar (layout setting header.announcement_*).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 */
$header = $settings['header'] ?? [];
if (empty($header['announcement_enabled']) || trim((string)($header['announcement_text'] ?? '')) === '') {
    return;
}
?>
<div class="sf-announcement">
<?php if (!empty($header['announcement_link'])) : ?>
    <a href="<?= h($header['announcement_link']) ?>"><?= h($header['announcement_text']) ?></a>
<?php else : ?>
    <?= h($header['announcement_text']) ?>
<?php endif; ?>
</div>
