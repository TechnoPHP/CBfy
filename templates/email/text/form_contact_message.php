<?php
/**
 * @var \App\View\AppView $this
 * @var string $storeName
 * @var array{name: string, email: string, phone: string|null, message: string} $message
 * @var string $pageTitle
 * @var string $adminLink
 */
?>
New message from the contact form on "<?= $pageTitle ?>" (<?= $storeName ?>):

Name:  <?= $message['name'] ?>

Email: <?= $message['email'] ?>

<?php if ($message['phone'] !== null) : ?>
Phone: <?= $message['phone'] ?>

<?php endif; ?>

<?= $message['message'] ?>


Reply to this email to answer. All messages: <?= $adminLink ?>
