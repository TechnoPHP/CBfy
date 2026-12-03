<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var string $storeName
 * @var string $link
 * @var int $minutes
 */
?>
Hello <?= $name ?>,

Someone asked to reset your <?= $storeName ?> password. If it was you, choose a new password:

<?= $link ?>


This link works once and expires in <?= (int)$minutes ?> minutes.
If you did not ask for this, ignore this email: your password stays the same.
