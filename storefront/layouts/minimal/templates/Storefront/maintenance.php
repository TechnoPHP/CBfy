<?php
/**
 * Minimal maintenance page.
 *
 * @var \App\View\StorefrontView $this
 * @var array<string, mixed> $store
 */
?>
<section class="sf-section sf-state">
    <div class="sf-container">
        <h1>Back soon</h1>
        <p class="sf-muted"><?= nl2br(h($store['maintenance_message'])) ?></p>
    </div>
</section>
