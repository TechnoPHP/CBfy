<?php
/**
 * Widget "Hero / slider" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 * @var array{template: string} $cmsPage
 */
$slides = $s['slides'];
if ($slides === []) {
    return;
}
$id = 'sf-hero-' . $widget['id'];
$many = count($slides) > 1;
$classes = 'sf-hero-block sf-hero-' . $s['height'] . ' sf-bg-' . $s['background'];
if ($s['overlay'] !== 'none') {
    $classes .= ' sf-overlay-' . $s['overlay'];
}
// The first slide's heading is the page's h1 when the page template shows no title of its own.
$tag = fn(int $i): string => $i === 0 && ($cmsPage['template'] ?? 'default') !== 'default' ? 'h1' : 'h2';
$button = function (?array $link, string $label, string $class): string {
    if ($link === null || $label === '') {
        return '';
    }

    return '<a class="btn btn-lg ' . $class . '" href="' . h($link['href']) . '"'
        . ($link['external'] ? ' rel="noopener noreferrer"' : '') . '>' . h($label) . '</a>';
};
?>
<div id="<?= h($id) ?>" class="<?= h($classes) ?><?= $many ? ' carousel slide' : '' ?>"<?= $many && $s['autoplay'] ? ' data-bs-ride="carousel"' : '' ?><?= $many ? ' aria-roledescription="carousel"' : '' ?>>
    <div class="<?= $many ? 'carousel-inner' : 'sf-hero-inner' ?>">
<?php foreach ($slides as $i => $slide) :
    $align = ['start' => 'text-start', 'center' => 'text-center mx-auto', 'end' => 'text-end ms-auto'][$slide['align']] ?? 'text-start';
    ?>
        <div class="sf-hero-slide<?= $many ? ' carousel-item' . ($i === 0 ? ' active' : '') : '' ?><?= $slide['image'] !== null ? ' sf-has-bg' : '' ?>"<?= $many ? ' role="group" aria-roledescription="slide" aria-label="' . ($i + 1) . ' of ' . count($slides) . '"' : '' ?>>
<?php if ($slide['image'] !== null) : ?>
            <img class="sf-block-bg" src="<?= h($slide['image']['url']) ?>" alt="<?= h($slide['image']['alt']) ?>"<?= $i === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?> decoding="async">
<?php endif; ?>
            <div class="sf-container sf-hero-content">
                <div class="sf-hero-text <?= $align ?>">
<?php if ($slide['heading'] !== '') : ?>
                    <<?= $tag($i) ?> class="sf-hero-heading"><?= h($slide['heading']) ?></<?= $tag($i) ?>>
<?php endif; ?>
<?php if ($slide['text'] !== '') : ?>
                    <p class="sf-hero-lead"><?= nl2br(h($slide['text'])) ?></p>
<?php endif; ?>
                    <div class="d-flex flex-wrap gap-2 sf-hero-actions">
                        <?= $button($slide['button_link'], $slide['button_label'], 'btn-sf-primary') ?>
                        <?= $button($slide['button2_link'], $slide['button2_label'], 'btn-sf-light') ?>
                    </div>
                </div>
            </div>
        </div>
<?php endforeach; ?>
    </div>
<?php if ($many) : ?>
    <button class="carousel-control-prev" type="button" data-bs-target="#<?= h($id) ?>" data-bs-slide="prev">
        <span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous slide</span>
    </button>
    <button class="carousel-control-next" type="button" data-bs-target="#<?= h($id) ?>" data-bs-slide="next">
        <span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next slide</span>
    </button>
<?php endif; ?>
</div>
