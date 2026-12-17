<?php
$delta = $stats['today'] - $stats['yesterday'];
$deltaTxt = ($delta >= 0 ? '▲ ' : '▼ ') . abs($delta) . ' vs yesterday';
$sum30 = array_sum(array_column($series, 'c'));
echo page_header('Overview', 'Traffic across all your redirect links.',
    '<a href="' . e(url('admin/analytics')) . '" class="btn btn-secondary btn-sm">' . icon('chart', 14) . 'Full analytics</a>');
?>
<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4 mb-5">
  <?= stat_card("Today's clicks", number_format($stats['today']), e($deltaTxt), 'activity', $delta >= 0 ? 'text-emerald-400' : 'text-red-400') ?>
  <?= stat_card('Unique visitors today', number_format($stats['uniq']), 'By anonymized IP', 'globe') ?>
  <?= stat_card('Total clicks', number_format($stats['total']), 'All time (within retention)', 'chart') ?>
  <?= stat_card('Active links', number_format($stats['active']), 'of ' . $stats['links'] . ' total', 'link') ?>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mb-5">
  <div class="card p-6 xl:col-span-2">
    <div class="flex items-center justify-between mb-6">
      <div>
        <div class="card-title">Clicks · last 30 days</div>
        <div class="text-xs text-zinc-500 mt-1"><?= number_format($sum30) ?> clicks</div>
      </div>
    </div>
    <?= bar_chart($series, 200) ?>
  </div>
  <div class="card p-6">
    <div class="card-title mb-5">Devices · 30 days</div>
    <?= breakdown($devices, 'device_label') ?>
  </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-5 gap-5">
  <div class="card xl:col-span-3 overflow-hidden">
    <div class="px-6 py-4 border-b border-line flex items-center justify-between">
      <div class="card-title">Top links · 30 days</div>
      <a href="<?= e(url('admin/links')) ?>" class="text-xs text-zinc-400 hover:text-white">View all →</a>
    </div>
    <?php if (!$top): ?>
      <div class="p-10 text-center">
        <p class="text-sm text-zinc-500 mb-4">No clicks yet. Create a link and share it.</p>
        <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary btn-sm"><?= icon('plus', 14) ?>Create link</a>
      </div>
    <?php else: $tmax = max(1, (int) $top[0]['c']); ?>
      <table class="tbl">
        <tbody>
        <?php foreach ($top as $t): ?>
          <tr>
            <td class="w-full">
              <div class="flex items-center gap-2">
                <span class="font-mono text-[13px] text-white">/go/<?= e($t['slug']) ?></span>
                <button data-copy="<?= e(short_url($t['slug'])) ?>" class="icon-btn icon-btn-sm" title="Copy"><?= icon('copy', 13) ?></button>
                <?php if (!$t['active']): ?><span class="badge badge-zinc">Paused</span><?php endif; ?>
              </div>
              <div class="text-[11.5px] text-zinc-500 font-mono truncate max-w-[340px] mt-0.5"><?= e(preg_replace('#^https?://#', '', $t['target_url'])) ?></div>
            </td>
            <td class="min-w-[140px]">
              <div class="flex items-center gap-3">
                <div class="flex-1 h-1.5 rounded-full bg-white/[.04]"><div class="h-1.5 rounded-full bg-indigo-500" style="width:<?= round($t['c'] / $tmax * 100) ?>%"></div></div>
                <span class="text-sm text-white tabular-nums w-10 text-right"><?= number_format((int) $t['c']) ?></span>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <div class="card xl:col-span-2 overflow-hidden">
    <div class="px-6 py-4 border-b border-line flex items-center justify-between">
      <div class="card-title">Recent activity</div>
      <a href="<?= e(url('admin/logs')) ?>" class="text-xs text-zinc-400 hover:text-white">All logs →</a>
    </div>
    <?php if (!$recent): ?>
      <div class="p-10 text-center text-sm text-zinc-500">Clicks will appear here in real time.</div>
    <?php else: ?>
      <ul class="divide-y divide-line">
        <?php foreach ($recent as $r): ?>
          <li class="px-6 py-3 flex items-center gap-3">
            <span class="text-lg leading-none"><?= country_flag($r['country']) ?></span>
            <div class="min-w-0 flex-1">
              <div class="text-[13px] text-zinc-200"><span class="font-mono">/<?= e($r['slug']) ?></span> <span class="text-zinc-500">· <?= device_label($r['device']) ?></span></div>
              <div class="text-[11px] text-zinc-500 truncate">from <?= e($r['ref_host'] ?: 'direct') ?></div>
            </div>
            <span class="text-[11px] text-zinc-500 shrink-0" title="<?= e($r['created_at']) ?>"><?= e(time_ago($r['created_at'])) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
