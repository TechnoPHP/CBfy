<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var string $storeName
 * @var string $link
 * @var int $minutes
 */
?>
<p>Hello <?= h($name) ?>,</p>
<p>Someone asked to reset your <strong><?= h($storeName) ?></strong> password. If it was you, choose a new password:</p>
<p style="margin:24px 0;"><a href="<?= h($link) ?>" style="background:#0d6efd;color:#ffffff;padding:12px 20px;border-radius:6px;text-decoration:none;display:inline-block;">Reset my password</a></p>
<p>This link works once and expires in <?= (int)$minutes ?> minutes. If the button does not work, copy this address into your browser:<br><span style="word-break:break-all;"><?= h($link) ?></span></p>
<p>If you did not ask for this, ignore this email: your password stays the same.</p>
