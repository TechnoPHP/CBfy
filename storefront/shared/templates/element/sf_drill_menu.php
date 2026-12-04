<?php
/**
 * Phone menu (Phase 06, CR-03 / P6-D16): the main menu as nested lists. With JavaScript it becomes
 * a drill-down: tap an item's arrow to see its sub-items, "Back" to return, "All in …" to open the
 * item itself. Without JavaScript every level is simply listed (indented).
 *
 * @var \App\View\StorefrontView $this
 * @var list<array{label: string, href: string, new_tab: bool, children: list<array<string, mixed>>}> $navigation
 * @var string $currentPath
 */
$counter = 0;
$render = function (array $items, ?array $parent) use (&$render, &$counter, $currentPath): string {
    $html = '<ul class="sf-drill-list">';
    if ($parent !== null) {
        $html .= '<li class="sf-drill-meta"><button type="button" class="sf-drill-back">'
            . '<span aria-hidden="true">&#8249;</span> Back</button></li>';
        if ($parent['href'] !== '#') {
            $html .= '<li class="sf-drill-meta"><a class="sf-drill-all" href="' . h($parent['href']) . '">All in '
                . h($parent['label']) . '</a></li>';
        }
    }
    foreach ($items as $item) {
        $current = $item['href'] === $currentPath ? ' aria-current="page"' : '';
        $target = !empty($item['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
        $html .= '<li class="sf-drill-item"><div class="sf-drill-row"><a href="' . h($item['href']) . '"' . $current . $target . '>'
            . h($item['label']) . '</a>';
        if ($item['children'] !== []) {
            $id = 'sf-drill-' . (++$counter);
            $html .= '<button type="button" class="sf-drill-next" aria-expanded="false" aria-controls="' . $id . '">'
                . '<span aria-hidden="true">&#8250;</span><span class="visually-hidden">Show the '
                . h($item['label']) . ' menu</span></button></div>'
                . '<div class="sf-drill-sub" id="' . $id . '">' . $render($item['children'], $item) . '</div>';
        } else {
            $html .= '</div>';
        }
        $html .= '</li>';
    }

    return $html . '</ul>';
};
?>
<nav class="sf-drill" aria-label="Menu" data-sf-drill>
    <?= $render($navigation, null) ?>
</nav>
