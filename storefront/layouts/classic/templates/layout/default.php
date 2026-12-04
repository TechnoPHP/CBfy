<?php
/**
 * Classic layout: page frame (Phase 05).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var array<string, array<string, mixed>> $settings
 * @var string $bodyClass
 */
?>
<!DOCTYPE html>
<html lang="<?= h($store['lang']) ?>">
<head>
<?= $this->element('sf_head') ?>
</head>
<body class="sf-classic <?= h($bodyClass) ?>">
<a class="sf-skip-link" href="#sf-main">Skip to content</a>
<?= $this->element('sf_admin_bar') ?>
<?= $this->element('sf_announcement') ?>
<?= $this->element('header') ?>
<main id="sf-main" tabindex="-1">
<?= $this->fetch('content') ?>
</main>
<?= $this->element('footer') ?>
<?= $this->element('sf_scripts') ?>
</body>
</html>
