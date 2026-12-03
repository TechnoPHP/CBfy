<?php
/**
 * Minimal HTML shell for React single-page apps.
 *
 * @var \App\View\AppView $this
 * @var string $title
 * @var string|null $csrfToken
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= h($csrfToken ?? '') ?>">
    <title><?= h($title ?? 'Admin') ?></title>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body>
    <?= $this->fetch('content') ?>
    <?= $this->fetch('script') ?>
</body>
</html>
