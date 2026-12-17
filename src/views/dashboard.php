<?php
$maxDay = max(1, max(array_column($series, 'c')));
$devTotal = max(1, array_sum(array_column($devices, 'c')));
$modeBadge = [
    'header302' => ['302', 'text-sky-300 bg-sky-500/10 border-sky-500/20'],
    'header307' => ['307', 'text-cyan-300 bg-cyan-500/10 border-cyan-500/20'],
    'meta'      => ['META', 'text-amber-300 bg-amber-500/10 border-amber-500/20'],
    'js'        => ['JS', 'text-violet-300 bg-violet-500/10 border-violet-500/20'],
];
$cards = [
    ['Total clicks', number_format($stats['total']), 'All time'],
    ["Today's clicks", number_format($stats['today']), date('D, d M')],
    ['Active links', number_format($stats['active']), 'of ' . $stats['links'] . ' total'],
];
?>
<div class="flex items-end justify-between mb-6">
  <div>
    <h1 class="text-2xl font-semibold text-white tracking-tight">Overview</h1>
    <p class="text-sm text-zinc-500 mt-1">Cloaked redirects with referrer stripping.</p>
  </div>
</div>

<!-- Stat cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
  <?php foreach ($cards as [$label, $val, $sub]): ?>
    <div class="card p-5">
      <div class="text-xs font-medium text-zinc-500 uppercase tracking-wider"><?= e($label) ?></div>
      <div class="text-3xl font-semibold text-white mt-2 tabular-nums"><?= e($val) ?></div>
      <div class="text-xs text-zinc-500 mt-1"><?= e($sub) ?></div>
    </div>
  <?php endforeach; ?>
  <div class="card p-5">
    <div class="text-xs font-medium text-zinc-500 uppercase tracking-wider">Top slugs · 30d</div>
    <?php if (!$top): ?>
      <div class="text-sm text-zinc-600 mt-3">No clicks yet.</div>
    <?php else: $topMax = max(1, (int) $top[0]['c']); ?>
      <ul class="mt-3 space-y-2">
        <?php foreach ($top as $t): ?>
          <li class="text-xs">
            <div class="flex justify-between mb-1"><span class="font-mono text-zinc-300 truncate">/<?= e($t['slug']) ?></span><span class="text-zinc-400 tabular-nums"><?= (int) $t['c'] ?></span></div>
            <div class="h-1 rounded bg-white/[.05]"><div class="h-1 rounded bg-indigo-500" style="width:<?= round($t['c'] / $topMax * 100) ?>%"></div></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<!-- Chart + devices -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-8">
  <div class="card p-5 lg:col-span-2">
    <div class="flex justify-between items-center mb-4">
      <div class="text-sm font-medium text-white">Clicks · last 14 days</div>
      <div class="text-xs text-zinc-500 tabular-nums"><?= array_sum(array_column($series, 'c')) ?> total</div>
    </div>
    <div class="flex items-end gap-1.5 h-32">
      <?php foreach ($series as $s): $h = $s['c'] ? max(4, round($s['c'] / $maxDay * 100)) : 2; ?>
        <div class="flex-1 group relative h-full flex items-end">
          <div class="w-full rounded-sm <?= $s['c'] ? 'bg-indigo-500/80 group-hover:bg-indigo-400' : 'bg-white/[.05]' ?>" style="height:<?= $h ?>%"></div>
          <div class="absolute -top-7 left-1/2 -translate-x-1/2 hidden group-hover:block text-[11px] bg-white text-zinc-900 px-1.5 py-0.5 rounded whitespace-nowrap z-10"><?= date('d M', strtotime($s['d'])) ?> · <?= $s['c'] ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="flex justify-between text-[11px] text-zinc-600 mt-2">
      <span><?= date('d M', strtotime($series[0]['d'])) ?></span><span>Today</span>
    </div>
  </div>
  <div class="card p-5">
    <div class="text-sm font-medium text-white mb-4">Devices · 30d</div>
    <?php if (!$devices): ?><div class="text-sm text-zinc-600">No data yet.</div><?php endif; ?>
    <div class="space-y-3">
      <?php foreach ($devices as $d): $pct = round($d['c'] / $devTotal * 100); ?>
        <div>
          <div class="flex justify-between text-xs mb-1"><span class="capitalize text-zinc-300"><?= e($d['device'] ?: 'unknown') ?></span><span class="text-zinc-500"><?= $pct ?>% · <?= (int) $d['c'] ?></span></div>
          <div class="h-1.5 rounded bg-white/[.05]"><div class="h-1.5 rounded bg-gradient-to-r from-indigo-500 to-violet-500" style="width:<?= $pct ?>%"></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Links table -->
<div class="card overflow-hidden">
  <div class="flex flex-wrap gap-3 items-center justify-between px-5 py-4 border-b border-white/[.06]">
    <div class="text-sm font-medium text-white">Links <span class="text-zinc-500 font-normal">(<?= count($links) ?>)</span></div>
    <input id="q" placeholder="Search slug, URL, tag, campaign…" class="inp !w-72 !py-1.5">
  </div>
  <?php if (!$links): ?>
    <div class="p-12 text-center">
      <div class="text-zinc-400 text-sm mb-4">No links yet. Create your first cloaked redirect.</div>
      <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary">Create link</a>
    </div>
  <?php else: ?>
  <div class="overflow-x-auto">
  <table class="w-full text-sm">
    <thead>
      <tr class="text-left text-[11px] uppercase tracking-wider text-zinc-500 border-b border-white/[.06]">
        <th class="px-5 py-3 font-medium">Short link</th>
        <th class="px-3 py-3 font-medium">Destination</th>
        <th class="px-3 py-3 font-medium">Mode</th>
        <th class="px-3 py-3 font-medium">Labels</th>
        <th class="px-3 py-3 font-medium text-right">Clicks</th>
        <th class="px-3 py-3 font-medium">Status</th>
        <th class="px-5 py-3"></th>
      </tr>
    </thead>
    <tbody id="rows">
    <?php foreach ($links as $l):
      $short = short_url($l['slug']);
      [$mb, $mc] = $modeBadge[$l['mode']] ?? ['?', 'text-zinc-300 border-zinc-700'];
      $search = strtolower($l['slug'] . ' ' . $l['target_url'] . ' ' . $l['tags'] . ' ' . $l['campaign'] . ' ' . $l['notes']);
    ?>
      <tr class="border-b border-white/[.04] hover:bg-white/[.02] <?= $l['active'] ? '' : 'opacity-55' ?>" data-s="<?= e($search) ?>">
        <td class="px-5 py-3.5 whitespace-nowrap">
          <div class="flex items-center gap-2">
            <span class="font-mono text-[13px] text-white">/go/<?= e($l['slug']) ?></span>
            <button data-copy="<?= e($short) ?>" class="p-1.5 rounded-md text-zinc-500 hover:text-white hover:bg-white/[.06]" title="Copy short link">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            </button>
          </div>
          <?php if ($l['notes']): ?><div class="text-[11px] text-zinc-500 mt-0.5 max-w-[220px] truncate" title="<?= e($l['notes']) ?>"><?= e($l['notes']) ?></div><?php endif; ?>
        </td>
        <td class="px-3 py-3.5 max-w-[300px]">
          <div class="truncate text-zinc-400 font-mono text-xs" title="<?= e($l['target_url']) ?>"><?= e(preg_replace('#^https?://#', '', $l['target_url'])) ?></div>
          <div class="flex gap-2 mt-1 text-[10px] text-zinc-600">
            <?php if ($l['passthrough']): ?><span>↪ passthrough</span><?php endif; ?>
            <?php if ($l['append_params']): ?><span>+ params</span><?php endif; ?>
            <?php if ($l['strip_params']): ?><span>✂ strip</span><?php endif; ?>
          </div>
        </td>
        <td class="px-3 py-3.5 whitespace-nowrap">
          <span class="inline-flex text-[10px] font-semibold px-1.5 py-0.5 rounded border <?= $mc ?>"><?= $mb ?></span>
          <?php if ($l['double_hop']): ?><span class="inline-flex text-[10px] font-semibold px-1.5 py-0.5 rounded border text-pink-300 bg-pink-500/10 border-pink-500/20 ml-1">2×HOP</span><?php endif; ?>
        </td>
        <td class="px-3 py-3.5">
          <div class="flex flex-wrap gap-1 max-w-[220px]">
            <?php if ($l['campaign']): ?><span class="text-[11px] px-1.5 py-0.5 rounded bg-indigo-500/10 text-indigo-300 border border-indigo-500/20"><?= e($l['campaign']) ?></span><?php endif; ?>
            <?php foreach (csv_list($l['tags']) as $tg): ?><span class="text-[11px] px-1.5 py-0.5 rounded bg-white/[.04] text-zinc-400 border border-white/[.06]">#<?= e($tg) ?></span><?php endforeach; ?>
          </div>
        </td>
        <td class="px-3 py-3.5 text-right tabular-nums text-zinc-200">
          <a href="<?= e(url('admin/logs?slug=' . rawurlencode($l['slug']))) ?>" class="hover:text-indigo-300"><?= number_format((int) $l['clicks']) ?></a>
        </td>
        <td class="px-3 py-3.5">
          <form method="post" action="<?= e(url('admin/links/toggle')) ?>"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
            <button class="relative inline-flex h-5 w-9 items-center rounded-full transition <?= $l['active'] ? 'bg-emerald-500' : 'bg-zinc-700' ?>" title="<?= $l['active'] ? 'Active — click to pause' : 'Paused — click to activate' ?>">
              <span class="inline-block h-3.5 w-3.5 rounded-full bg-white transition <?= $l['active'] ? 'translate-x-[18px]' : 'translate-x-[3px]' ?>"></span>
            </button>
          </form>
        </td>
        <td class="px-5 py-3.5 whitespace-nowrap text-right">
          <a href="<?= e(url('admin/links/edit?id=' . (int) $l['id'])) ?>" class="btn btn-ghost !px-2.5 !py-1.5">Edit</a>
          <form method="post" action="<?= e(url('admin/links/delete')) ?>" class="inline" data-confirm="Delete /go/<?= e($l['slug']) ?> and all its click logs?"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
            <button class="btn btn-danger !px-2.5 !py-1.5">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>

<script>
const q=document.getElementById('q');
q&&q.addEventListener('input',()=>{const v=q.value.toLowerCase().trim();document.querySelectorAll('#rows tr').forEach(r=>{r.style.display=!v||r.dataset.s.includes(v)?'':'none';});});
</script>
