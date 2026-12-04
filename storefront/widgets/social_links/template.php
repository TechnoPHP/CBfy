<?php
/**
 * Widget "Social links" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 * @var array<string, array<string, mixed>> $settings Layout settings (footer.social_links)
 * @var array<string, string> $socialNetworks
 */
$links = array_filter((array)($settings['footer']['social_links'] ?? []), fn($url): bool => is_string($url) && $url !== '');
if ($links === []) {
    if ($sample) {
        echo '<div class="sf-placeholder"><span>Add your social links in Design → Layout settings → Footer</span></div>';
    }

    return;
}
$align = ['start' => 'justify-content-start', 'center' => 'justify-content-center', 'end' => 'justify-content-end'][$s['align']] ?? '';
?>
<div class="sf-social-widget">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading h5 <?= $s['align'] === 'center' ? 'text-center' : ($s['align'] === 'end' ? 'text-end' : '') ?>"><?= h($s['heading']) ?></h2>
<?php endif; ?>
    <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0 <?= $align ?>">
<?php foreach ($links as $network => $url) : ?>
<?php if (isset($socialNetworks[$network])) : ?>
        <li><a class="<?= $s['style'] === 'buttons' ? 'btn btn-sf-outline btn-sm' : 'sf-social-icon' ?>" href="<?= h($url) ?>" target="_blank" rel="noopener noreferrer"><?= h($socialNetworks[$network]) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
    </ul>
</div>
