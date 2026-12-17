<?php
declare(strict_types=1);

/** Reusable UI fragments for the admin views. */

function page_header(string $title, string $sub = '', string $actions = ''): string
{
    return '<div class="flex flex-wrap items-end justify-between gap-4 mb-7"><div>'
        . '<h1 class="text-[26px] font-semibold text-white tracking-tight">' . e($title) . '</h1>'
        . ($sub !== '' ? '<p class="text-sm text-zinc-500 mt-1.5">' . e($sub) . '</p>' : '')
        . '</div>' . ($actions !== '' ? '<div class="flex items-center gap-2">' . $actions . '</div>' : '') . '</div>';
}

function stat_card(string $label, string $value, string $sub = '', string $ic = 'activity', string $subClass = 'text-zinc-500'): string
{
    return '<div class="card p-5"><div class="flex items-center justify-between">'
        . '<span class="text-[12.5px] font-medium text-zinc-400">' . e($label) . '</span>'
        . '<span class="w-8 h-8 rounded-lg bg-white/[.04] border border-line grid place-items-center text-zinc-400">' . icon($ic, 15) . '</span></div>'
        . '<div class="text-[28px] font-semibold text-white mt-3 tabular-nums tracking-tight">' . e($value) . '</div>'
        . '<div class="text-xs mt-1 ' . $subClass . '">' . $sub . '</div></div>';
}

/** Vertical bar chart from [['d'=>Y-m-d,'c'=>int], ...] */
function bar_chart(array $series, int $height = 180): string
{
    $max = max(1, ...array_map(fn($s) => (int) $s['c'], $series));
    $n   = count($series);
    $h   = '<div class="relative" style="height:' . $height . 'px">';
    // grid lines
    $h .= '<div class="absolute inset-0 flex flex-col justify-between pointer-events-none">';
    foreach ([1, .5, 0] as $g) {
        $h .= '<div class="border-t border-dashed border-white/[.05] relative"><span class="absolute -top-2 -left-0 text-[10px] text-zinc-600 bg-ink-900 pr-1">' . (int) round($max * $g) . '</span></div>';
    }
    $h .= '</div><div class="absolute inset-0 pl-8 flex items-end gap-[3px]">';
    foreach ($series as $i => $s) {
        $c   = (int) $s['c'];
        $pct = $c ? max(3, $c / $max * 100) : 1.5;
        $lbl = date('D, d M', strtotime($s['d']));
        $h .= '<div class="group relative flex-1 h-full flex items-end">'
            . '<div class="w-full rounded-t-[3px] transition ' . ($c ? 'bg-indigo-500/70 group-hover:bg-indigo-400' : 'bg-white/[.04]') . '" style="height:' . $pct . '%"></div>'
            . '<div class="chart-tip">' . e($lbl) . '<b class="text-white ml-1.5">' . $c . '</b></div></div>';
    }
    $h .= '</div></div><div class="flex justify-between pl-8 mt-2 text-[10.5px] text-zinc-600">'
        . '<span>' . e(date('d M', strtotime($series[0]['d']))) . '</span>'
        . ($n > 8 ? '<span>' . e(date('d M', strtotime($series[intdiv($n, 2)]['d']))) . '</span>' : '')
        . '<span>Today</span></div>';
    return $h;
}

/** Horizontal breakdown list. $fmt formats the key for display. */
function breakdown(array $rows, ?callable $fmt = null, string $empty = 'No data yet.'): string
{
    if (!$rows) {
        return '<div class="text-sm text-zinc-600 py-6 text-center">' . e($empty) . '</div>';
    }
    $total = max(1, array_sum(array_map(fn($r) => (int) $r['c'], $rows)));
    $h = '<ul class="space-y-3">';
    foreach ($rows as $r) {
        $pct = round($r['c'] / $total * 100);
        $key = $fmt ? $fmt((string) $r['k']) : e($r['k'] !== '' ? $r['k'] : '—');
        $h .= '<li><div class="flex items-center justify-between text-[13px] mb-1.5 gap-3"><span class="text-zinc-300 truncate">' . $key . '</span>'
            . '<span class="text-zinc-500 tabular-nums shrink-0">' . number_format((int) $r['c']) . ' <span class="text-zinc-600">· ' . $pct . '%</span></span></div>'
            . '<div class="h-1.5 rounded-full bg-white/[.04]"><div class="h-1.5 rounded-full bg-gradient-to-r from-indigo-500 to-violet-500" style="width:' . $pct . '%"></div></div></li>';
    }
    return $h . '</ul>';
}

function device_label(string $d): string
{
    $map = ['mobile' => 'Mobile', 'tablet' => 'Tablet', 'desktop' => 'Desktop', 'bot' => 'Bot / preview', 'unknown' => 'Unknown'];
    return e($map[$d] ?? ($d ?: 'Unknown'));
}

function mode_badge(string $mode): string
{
    $map = [
        'header302'  => ['302', 'badge-sky'],
        'header307'  => ['307', 'badge-cyan'],
        'meta'       => ['META', 'badge-amber'],
        'js'         => ['JS', 'badge-violet'],
        'custom-ref' => ['CUSTOM REF', 'badge-emerald'],
    ];
    $base = str_replace('+hop', '', $mode);
    [$t, $c] = $map[$base] ?? [strtoupper($base), 'badge-zinc'];
    return '<span class="badge ' . $c . '">' . e($t) . '</span>' . (str_ends_with($mode, '+hop') ? ' <span class="badge badge-pink">2×HOP</span>' : '');
}

function referrer_summary(array $l): string
{
    if (($l['ref_mode'] ?? 'none') === 'custom') {
        $name = (int) $l['bridge_id'] === 0 ? (parse_url(base_url(), PHP_URL_HOST) ?: 'built-in') : ($l['bridge_name'] ?? 'bridge');
        return '<span class="badge badge-emerald">' . icon('globe', 11) . ' Custom</span><div class="text-[11px] text-zinc-500 mt-1 truncate max-w-[150px]">' . e($name) . '</div>';
    }
    return '<span class="badge badge-zinc">' . icon('eye-off', 11) . ' Hidden</span><div class="mt-1">' . mode_badge($l['mode'] . ((int) $l['double_hop'] ? '+hop' : '')) . '</div>';
}
