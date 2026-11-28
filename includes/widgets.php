<?php
/** Dashboard building blocks: stat cards, gradient panels, weekly bar chart, donut chart. */
function stat_card(string $label, $value, string $sub, string $ico, string $href): string {
    return '<div class="stat"><div class="stat-top"><span>' . e($label) . '</span><a class="arrow" href="' . e(url($href)) . '" aria-label="Open ' . e($label) . '">' . icon('arrow') . '</a></div><strong>' . e((string)$value) . '</strong><small>' . icon($ico) . e($sub) . '</small></div>';
}
function glass_panel(string $title, $total, array $subs, string $tone, string $href): string {
    $h = '<div class="panel p-' . $tone . '"><div class="panel-head"><span>' . e($title) . ' <b>' . e((string)$total) . '</b></span><a class="arrow" href="' . e(url($href)) . '" aria-label="Open ' . e($title) . '">' . icon('arrow') . '</a></div><div class="subs">';
    foreach ($subs as $label => $n) $h .= '<div class="sub"><small>' . e($label) . '</small><strong>' . e((string)$n) . '</strong></div>';
    return $h . '</div></div>';
}
function weekly_chart(string $title, string $caption, array $days): string {
    $sum = array_sum($days);
    $top = max(4, (int)(ceil(max($days ?: [0]) / 4) * 4));
    $h = '<div class="card"><div class="chart-head"><div><h3>' . e($title) . '</h3><div class="big-n">' . $sum . '<small>' . e($caption) . '</small></div></div><span class="chip-static">Last 7 days</span></div><div class="wk"><div class="wk-y">';
    for ($i = 0; $i <= 4; $i++) $h .= '<span>' . (int)round($top * $i / 4) . '</span>';
    $h .= '</div><div class="wk-main"><div class="wk-plot">';
    foreach ($days as $d => $n) $h .= '<div class="wk-col" title="' . e("$d: $n") . '"><div class="wk-bar" style="height:' . round($n / $top * 100, 1) . '%">' . ($n ? '<em>' . $n . '</em>' : '') . '</div></div>';
    $h .= '</div><div class="wk-x">';
    foreach (array_keys($days) as $d) $h .= '<span>' . e($d) . '</span>';
    return $h . '</div></div></div></div>';
}
/** $slices: label => [count, color]. */
function donut_card(string $title, array $slices, string $unit = 'Total requests'): string {
    $total = array_sum(array_column($slices, 0)); $stops = []; $acc = 0.0;
    foreach ($slices as [$n, $c]) {
        if ($total && $n) { $from = $acc; $acc += $n / $total * 100; $stops[] = $c . ' ' . round($from, 2) . '% ' . round($acc, 2) . '%'; }
    }
    $bg = $stops ? 'conic-gradient(' . implode(',', $stops) . ')' : 'conic-gradient(#eadfce 0 100%)';
    $h = '<div class="card"><div class="chart-head"><h3>' . e($title) . '</h3></div><div class="donut-wrap"><div class="donut" style="background:' . $bg . '"><div><strong>' . $total . '</strong><small>' . e($unit) . '</small></div></div></div><div class="legend">';
    foreach ($slices as $label => [$n, $c]) $h .= '<span><i style="--c:' . $c . '"></i>' . e($label) . ' ' . (int)$n . '</span>';
    return $h . '</div></div>';
}
