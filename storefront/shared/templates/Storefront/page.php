<?php
/**
 * A CMS page built with the page builder (Phase 06), shared by every layout (a layout may
 * override it with its own templates/Storefront/page.php).
 *
 * Sections → columns (Bootstrap grid, widths per device) → widgets. Section colors come from theme
 * color names; a background image is an <img> (no inline styles: the CSP forbids them).
 *
 * @var \App\View\StorefrontView $this
 * @var array{uuid: string, title: string, template: string, is_home: bool} $cmsPage
 * @var array{sections: list<array<string, mixed>>, templates: array<string, string>} $cms
 * @var string|null $formToken
 * @var array{widget: string, errors: array<string, string>, values: array<string, string>, message: string|null}|null $formState
 * @var string|null $sentWidget
 * @var bool $sample
 */
$padding = ['none' => 'sf-pad-0', 's' => 'sf-pad-s', 'm' => 'sf-pad-m', 'l' => 'sf-pad-l'];
$align = ['start' => 'align-items-start', 'center' => 'align-items-center', 'end' => 'align-items-end'];
?>
<?php if ($cmsPage['template'] === 'default') : ?>
<div class="sf-container sf-page-head">
    <h1 class="sf-page-title"><?= h($cmsPage['title']) ?></h1>
</div>
<?php endif; ?>
<?php if ($cms['sections'] === [] && $sample) : ?>
<div class="sf-container sf-pad-l">
    <p class="sf-muted text-center mb-0">This page is empty. Add a section in the page builder.</p>
</div>
<?php endif; ?>
<?php foreach ($cms['sections'] as $section) :
    $s = $section['settings'];
    $classes = ['sf-block', $padding[$s['padding']] ?? 'sf-pad-m'];
    if ($s['background'] !== 'none') {
        $classes[] = 'sf-bg-' . $s['background'];
    }
    if ($section['background_image'] !== null) {
        $classes[] = 'sf-has-bg';
        if ($s['overlay'] !== 'none') {
            $classes[] = 'sf-overlay-' . $s['overlay'];
        }
    }
    if ($section['visibility'] !== '') {
        $classes[] = $section['visibility'];
    }
    ?>
<section class="<?= h(implode(' ', $classes)) ?>" id="<?= h($section['id']) ?>">
<?php if ($section['background_image'] !== null) : ?>
    <img class="sf-block-bg" src="<?= h($section['background_image']['url']) ?>" alt="" aria-hidden="true" loading="lazy" decoding="async">
<?php endif; ?>
    <div class="<?= $s['width'] === 'full' ? 'sf-container-full' : 'sf-container' ?>">
        <div class="row <?= $s['width'] === 'full' ? 'g-0' : 'g-4' ?> <?= h($align[$s['align']] ?? '') ?>">
<?php foreach ($section['columns'] as $column) : ?>
            <div class="<?= h($column['class']) ?>">
<?php foreach ($column['widgets'] as $widget) :
    $state = $formState !== null && $formState['widget'] === $widget['id'] ? $formState : null;
    ?>
                <div class="sf-widget sf-w-<?= h($widget['type']) ?><?= $widget['visibility'] !== '' ? ' ' . h($widget['visibility']) : '' ?>" id="<?= h($widget['id']) ?>">
<?= $this->widget($widget['type'], $cms['templates'][$widget['type']], [
    'widget' => ['id' => $widget['id'], 'type' => $widget['type']],
    's' => $widget['settings'],
    'data' => $widget['data'],
    'available' => $widget['available'],
    'formState' => $state,
    'sent' => $sentWidget === $widget['id'],
]) ?>
                </div>
<?php endforeach; ?>
            </div>
<?php endforeach; ?>
        </div>
    </div>
</section>
<?php endforeach; ?>
