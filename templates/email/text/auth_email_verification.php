<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var string $storeName
 * @var string $link
 * @var int $hours
 */
?>
Hello <?= $name ?>,

Thanks for creating an account at <?= $storeName ?>. Please confirm your email address:

<?= $link ?>


This link works once and expires in <?= (int)$hours ?> hours.
If you did not create an account, ignore this email.
