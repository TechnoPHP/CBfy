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
<p>Hello <?= h($name) ?>,</p>
<?php if ($owner) : ?>
<p>Your store <strong><?= h($storeName) ?></strong> is ready. You are its <strong>Super Admin (Owner)</strong>. Choose a password to open the store admin.</p>
<?php else : ?>
<p>You have been invited to administer <strong><?= h($storeName) ?></strong>. Choose a password to accept the invitation.</p>
<?php endif; ?>
<p style="margin:24px 0;"><a href="<?= h($link) ?>" style="background:#0d6efd;color:#ffffff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block;">Set my password</a></p>
<p>This link works once and expires in <?= (int)$hours ?> hours. If the button does not work, copy this address into your browser:<br><span style="word-break:break-all;"><?= h($link) ?></span></p>
<p>If you did not expect this email, you can ignore it.</p>
