<?php
/**
 * Widget "Countdown" (Phase 06). Variables (renderer contract, PageRenderer):
 *
 * @var \App\View\StorefrontView $this
 * @var array{id: string, type: string} $widget
 * @var array<string, mixed> $s Resolved settings (links → [href, external] or null, media → [url, alt, width, height] or null)
 * @var array<string, mixed> $data Data for data-backed widgets
 * @var bool $sample Staff preview
 */
// The numbers are filled in by the storefront script from data-ends (milliseconds, store time zone
// already applied on the server). Without JavaScript the end date is shown.
$moment = $s['ends_at'];
if ($moment === null) {
    if ($sample) {
        echo '<div class="sf-placeholder"><span>Choose when the countdown ends</span></div>';
    }

    return;
}
if ($moment['over'] && $s['when_over'] === 'hide') {
    return;
}
$bg = $s['background'] !== 'none' ? ' sf-bg-' . $s['background'] : '';
?>
<div class="sf-countdown text-center<?= h($bg) ?>" data-sf-countdown data-ends="<?= (int)$moment['epoch_ms'] ?>" data-when-over="<?= h($s['when_over']) ?>">
<?php if ($s['heading'] !== '') : ?>
    <h2 class="sf-heading h4"><?= h($s['heading']) ?></h2>
<?php endif; ?>
<?php if ($moment['over']) : ?>
    <p class="mb-0 sf-countdown-over"><?= h($s['over_message']) ?></p>
<?php else : ?>
    <p class="sf-countdown-units mb-0" aria-live="off">
        <span><strong data-unit="days">–</strong> days</span>
        <span><strong data-unit="hours">–</strong> hours</span>
        <span><strong data-unit="minutes">–</strong> minutes</span>
        <span><strong data-unit="seconds">–</strong> seconds</span>
    </p>
    <p class="small sf-muted mb-0 mt-2">Ends <?= h($moment['label']) ?></p>
    <p class="mb-0 sf-countdown-over" hidden><?= h($s['over_message']) ?></p>
<?php endif; ?>
</div>
