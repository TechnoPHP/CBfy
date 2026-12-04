<?php
/**
 * Classic maintenance page (storefront status "maintenance", Phase 04 setting).
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 */
?>
<section class="sf-section sf-state">
    <div class="sf-container text-center">
        <h1>We'll be back soon</h1>
        <p class="sf-muted"><?= nl2br(h($store['maintenance_message'])) ?></p>
    </div>
</section>
