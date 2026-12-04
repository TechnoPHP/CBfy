<?php
/**
 * Footer locations (Phase 05 Addendum A, P5-D10): every active location the store admin marked
 * "show in footer" (default: the primary one), then the store's contacts.
 *
 * @var \App\View\StorefrontView $this
 * @var list<array<string, mixed>> $footerLocations
 * @var array<string, mixed> $store
 */
?>
<?php foreach ($footerLocations as $location) : ?>
<address class="mb-2">
<?php if (count($footerLocations) > 1) : ?>
    <strong><?= h($location['label']) ?></strong><br>
<?php endif; ?>
    <?= h($location['line1']) ?><br>
<?php if (!empty($location['line2'])) : ?>
    <?= h($location['line2']) ?><br>
<?php endif; ?>
    <?= h(trim($location['city'] . ' ' . ($location['postal_code'] ?? ''))) ?><?= !empty($location['region']) ? ', ' . h($location['region']) : '' ?><br>
    <?= h($location['country_name']) ?>
<?php if (!empty($location['phone'])) : ?>
    <br><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', (string)$location['phone'])) ?>"><?= h($location['phone']) ?></a>
<?php endif; ?>
</address>
<?php endforeach; ?>
<?php if ($store['contact_email'] !== '') : ?>
<div><a href="mailto:<?= h($store['contact_email']) ?>"><?= h($store['contact_email']) ?></a></div>
<?php endif; ?>
<?php if ($store['contact_phone'] !== '') : ?>
<div><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $store['contact_phone'])) ?>"><?= h($store['contact_phone']) ?></a></div>
<?php endif; ?>
