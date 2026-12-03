<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var string $storeName
 * @var string $link
 * @var int $hours
 * @var bool $owner
 */
?>
Hello <?= $name ?>,

<?php if ($owner) : ?>
Your store <?= $storeName ?> is ready. You are its Super Admin (Owner). Choose a password to open the store admin:
<?php else : ?>
You have been invited to administer <?= $storeName ?>. Choose a password to accept the invitation:
<?php endif; ?>

<?= $link ?>


This link works once and expires in <?= (int)$hours ?> hours.
If you did not expect this email, you can ignore it.
