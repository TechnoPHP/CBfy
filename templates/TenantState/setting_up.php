<?php
/**
 * 503: store is being provisioned.
 *
 * @var \App\View\AppView $this
 * @var string|null $storeName
 */
$this->assign('title', 'Store is being set up');
?>
<h1 id="state-title"><?= $storeName ? h($storeName) . ' is being set up' : 'This store is being set up' ?></h1>
<p>We're getting everything ready. Please check back in a few minutes.</p>
