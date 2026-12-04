<?php
/**
 * Shared <head> content for every layout (Phase 05).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 * @var string $pageTitle
 * @var string|null $metaDescription
 * @var string|null $canonical
 * @var bool $noindex
 * @var string|null $faviconUrl
 * @var string $cssEntry
 * @var string $themeCss
 * @var string $extraCss
 * @var string $cspNonce
 */
?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?></title>
<?php if (!empty($metaDescription)) : ?>
    <meta name="description" content="<?= h($metaDescription) ?>">
<?php endif; ?>
<?php if ($noindex) : ?>
    <meta name="robots" content="noindex, nofollow">
<?php elseif (!empty($canonical)) : ?>
    <link rel="canonical" href="<?= h($canonical) ?>">
<?php endif; ?>
<?php if (!empty($faviconUrl)) : ?>
    <link rel="icon" href="<?= h($faviconUrl) ?>">
<?php endif; ?>
    <?= $this->Vite->styles($cssEntry) ?>
    <style nonce="<?= h($cspNonce) ?>">:root{<?= $themeCss ?>}<?= $extraCss ?></style>
