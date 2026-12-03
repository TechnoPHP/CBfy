<?php
/**
 * Layout for authentication emails (Phase 03). Plain, inline-styled HTML that renders in
 * common mail clients. Content is escaped by the templates.
 *
 * @var \App\View\AppView $this
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= h($this->fetch('title')) ?></title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2328;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;">
        <tr>
            <td style="padding:32px;font-size:15px;line-height:1.5;">
                <?= $this->fetch('content') ?>
            </td>
        </tr>
    </table>
</body>
</html>
