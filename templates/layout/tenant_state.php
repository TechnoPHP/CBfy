<?php
/**
 * Layout for store state pages (not found / being set up / unavailable).
 *
 * Self-contained (no JS, no external assets) so it renders even when the frontend build
 * or a dependency is down. Never shows tenant data except the display name of a KNOWN store.
 *
 * @var \App\View\AppView $this
 * @var int $status
 * @var string|null $requestId
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($this->fetch('title')) ?></title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: #f8f9fa; color: #212529; }
        main { max-width: 32rem; padding: 2.5rem; margin: 1rem; background: #fff; border-radius: .5rem;
            box-shadow: 0 .125rem .5rem rgba(0, 0, 0, .08); text-align: center; }
        h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
        p { margin: 0 0 .75rem; line-height: 1.5; color: #495057; }
        .ref { font-size: .75rem; color: #6c757d; margin-top: 1.5rem; }
        @media (prefers-color-scheme: dark) {
            body { background: #212529; color: #f8f9fa; }
            main { background: #2b3035; }
            p { color: #ced4da; }
            .ref { color: #adb5bd; }
        }
    </style>
</head>
<body>
    <main role="main" aria-labelledby="state-title">
        <?= $this->fetch('content') ?>
        <?php if (!empty($requestId)) : ?>
            <p class="ref">Reference: <?= h($requestId) ?></p>
        <?php endif; ?>
    </main>
</body>
</html>
