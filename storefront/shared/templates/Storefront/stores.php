<?php
/**
 * "Our stores" page (Phase 05 Addendum A), shared by every layout (a layout may override it with
 * its own templates/Storefront/stores.php). Uses only theme tokens and .sf-* classes.
 *
 * @var \App\View\StorefrontView $this
 * @var list<array<string, mixed>> $locatorLocations
 * @var string $timezone
 * @var string|null $mapKey
 */
use App\Storefront\OpeningHours;

$types = ['store' => 'Shop', 'pickup' => 'Pick-up point', 'warehouse' => 'Warehouse', 'registered' => 'Office', 'other' => ''];
?>
<section class="sf-section" aria-labelledby="sf-stores-title">
    <div class="sf-container">
        <h1 id="sf-stores-title" class="mb-4">Our stores</h1>
        <div class="row g-4">
<?php foreach ($locatorLocations as $location) :
    $status = OpeningHours::status($location['opening_hours'], $timezone);
    $hasPin = $location['latitude'] !== null && $location['longitude'] !== null;
    $destination = $hasPin
        ? $location['latitude'] . ',' . $location['longitude']
        : implode(', ', array_filter([$location['line1'], $location['line2'], $location['city'], $location['postal_code'], $location['country_name']]));
    ?>
            <div class="col-md-6">
                <article class="sf-card p-4 sf-location">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h2 class="h4 mb-0"><?= h($location['label']) ?></h2>
<?php if (($types[$location['type']] ?? '') !== '') : ?>
                        <span class="sf-sample-label"><?= h($types[$location['type']]) ?></span>
<?php endif; ?>
<?php if ($status['open_now'] !== null) : ?>
                        <span class="sf-badge<?= $status['open_now'] ? '' : ' sf-badge-closed' ?>"><?= $status['open_now'] ? 'Open now' : 'Closed now' ?></span>
<?php endif; ?>
                    </div>
                    <address class="mb-3">
                        <?= h($location['line1']) ?><br>
<?php if (!empty($location['line2'])) : ?>
                        <?= h($location['line2']) ?><br>
<?php endif; ?>
                        <?= h(trim($location['city'] . ' ' . ($location['postal_code'] ?? ''))) ?><?= !empty($location['region']) ? ', ' . h($location['region']) : '' ?><br>
                        <?= h($location['country_name']) ?>
                    </address>
<?php if (!empty($location['phone'])) : ?>
                    <div><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', (string)$location['phone'])) ?>"><?= h($location['phone']) ?></a></div>
<?php endif; ?>
<?php if (!empty($location['email'])) : ?>
                    <div><a href="mailto:<?= h($location['email']) ?>"><?= h($location['email']) ?></a></div>
<?php endif; ?>
<?php if ($location['pickup_available']) : ?>
                    <p class="sf-muted small mt-2 mb-0">Order online and collect here.</p>
<?php endif; ?>
<?php if ($status['open_now'] !== null) : ?>
                    <h3 class="h6 mt-3">Opening hours</h3>
                    <table class="table table-sm mb-1 sf-hours">
                        <tbody>
<?php foreach ($status['week'] as $day) : ?>
                            <tr<?= $day['day'] === $status['today'] ? ' class="fw-semibold" aria-current="date"' : '' ?>>
                                <th scope="row" class="fw-normal"><?= h($day['name']) ?></th>
                                <td><?= $day['hours'] !== null ? h($day['hours']) : 'Closed' ?></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
<?php if ($status['note'] !== '') : ?>
                    <p class="sf-muted small"><?= h($status['note']) ?></p>
<?php endif; ?>
<?php endif; ?>
                    <a class="btn btn-sf-primary btn-sm mt-2" rel="noopener noreferrer" target="_blank"
                        href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= h(rawurlencode($destination)) ?>">Get directions</a>
<?php if ($mapKey !== null && $hasPin) : ?>
                    <iframe class="sf-map mt-3" title="Map: <?= h($location['label']) ?>" loading="lazy"
                        referrerpolicy="strict-origin-when-cross-origin"
                        src="https://www.google.com/maps/embed/v1/place?key=<?= h(rawurlencode($mapKey)) ?>&amp;q=<?= h(rawurlencode($destination)) ?>"></iframe>
<?php endif; ?>
                </article>
            </div>
<?php endforeach; ?>
        </div>
    </div>
</section>
