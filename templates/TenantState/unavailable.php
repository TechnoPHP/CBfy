<?php
/**
 * 503: store suspended, in an error state, or temporarily unreachable.
 * The reason is intentionally not shown to visitors.
 *
 * @var \App\View\AppView $this
 * @var string|null $storeName
 */
$this->assign('title', 'Store temporarily unavailable');
?>
<h1 id="state-title"><?= $storeName ? h($storeName) . ' is temporarily unavailable' : 'This store is temporarily unavailable' ?></h1>
<p>Please try again later.</p>
