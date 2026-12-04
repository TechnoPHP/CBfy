<?php
/**
 * Social links (layout setting footer.social_links; https URLs only).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, array<string, mixed>> $settings
 * @var array<string, string> $socialNetworks
 */
$links = (array)($settings['footer']['social_links'] ?? []);
if ($links === []) {
    return;
}
?>
<ul class="sf-social" aria-label="Social media">
<?php foreach ($links as $network => $url) : ?>
<?php if (isset($socialNetworks[$network]) && is_string($url) && $url !== '') : ?>
    <li><a href="<?= h($url) ?>" rel="noopener noreferrer" target="_blank"><?= h($socialNetworks[$network]) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
</ul>
