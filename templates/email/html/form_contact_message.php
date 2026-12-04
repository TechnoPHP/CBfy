<?php
/**
 * @var \App\View\AppView $this
 * @var string $storeName
 * @var array{name: string, email: string, phone: string|null, message: string} $message
 * @var string $pageTitle
 * @var string $adminLink
 */
?>
<p>New message from the contact form on <strong><?= h($pageTitle) ?></strong> (<?= h($storeName) ?>):</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 16px;">
    <tr><td style="padding:2px 12px 2px 0;color:#59636e;">Name</td><td><?= h($message['name']) ?></td></tr>
    <tr><td style="padding:2px 12px 2px 0;color:#59636e;">Email</td><td><?= h($message['email']) ?></td></tr>
<?php if ($message['phone'] !== null) : ?>
    <tr><td style="padding:2px 12px 2px 0;color:#59636e;">Phone</td><td><?= h($message['phone']) ?></td></tr>
<?php endif; ?>
</table>
<p style="white-space:pre-wrap;border-left:3px solid #d0d7de;padding-left:12px;"><?= h($message['message']) ?></p>
<p>Reply to this email to answer. <a href="<?= h($adminLink) ?>">See all messages</a></p>
