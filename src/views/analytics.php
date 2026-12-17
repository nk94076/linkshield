<?php
$ranges = [1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'];
$q = fn(array $p) => url('admin/analytics?' . http_build_query(array_filter($p + ['days' => $days, 'link' => $linkId])));
$selSlug = '';
foreach ($allLinks as $al) {
    if ((int) $al['id'] === $linkId) {
        $selSlug = $al['slug'];
    }
}
echo page_header('Analytics', $selSlug !== '' ? 'Performance of /go/' . $selSlug : 'Performance across all links.');
$hourMap = array_column($hours, 'c', 'k');
$hourMax = max(1, ...array_map('intval', array_values($hourMap) ?: [0]));
?>
<div class="flex flex-wrap items-center gap-3 mb-6">
  <div class="seg">
    <?php foreach ($ranges as $d => $label): ?>
      <a href="<?= e($q(['days' => $d])) ?>" class="seg-item <?= $days === $d ? 'seg-item-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <form method="get" action="<?= e(url('admin/analytics')) ?>">
    <input type="hidden" name="days" value="<?= $days ?>">
    <select name="link" class="input input-sm w-60" onchange="this.form.submit()">
      <option value="">All links</option>
      <?php foreach ($allLinks as $al): ?><option value="<?= (int) $al['id'] ?>" <?= (int) $al['id'] === $linkId ? 'selected' : '' ?>>/go/<?= e($al['slug']) ?></option><?php endforeach; ?>
    </select>
  </form>
  <?php if ($linkId): ?><a href="<?= e(url('admin/links/edit?id=' . $linkId)) ?>" class="btn btn-secondary btn-sm"><?= icon('edit', 14) ?>Edit link</a><?php endif; ?>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
  <?= stat_card('Clicks', number_format($total), e($ranges[$days]), 'activity') ?>
  <?= stat_card('Unique visitors', number_format($uniq), 'By anonymized IP', 'globe') ?>
  <?= stat_card('Avg. per day', number_format($total / max(1, $days), 1), 'Over selected range', 'chart') ?>
</div>

<div class="card p-6 mb-5">
  <div class="card-title mb-6">Daily clicks<?= $days === 1 ? ' · last 7 days' : '' ?></div>
  <?= bar_chart($series, 210) ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-5">
  <div class="card p-6">
    <div class="card-title mb-5">Countries</div>
    <?= breakdown($countries, fn($k) => '<span class="mr-1.5">' . country_flag($k) . '</span>' . e($k ?: 'Unknown'), 'No country data. Use Cloudflare (CF-IPCountry) to enable.') ?>
  </div>
  <div class="card p-6">
    <div class="card-title mb-5">Devices</div>
    <?= breakdown($devices, 'device_label') ?>
  </div>
  <div class="card p-6">
    <div class="card-title mb-5">Traffic sources <span class="text-zinc-500 font-normal text-xs">(internal only)</span></div>
    <?= breakdown($sources, fn($k) => '<span class="font-mono text-[12px]">' . e($k ?: 'direct / hidden') . '</span>') ?>
  </div>
  <?php if (!$linkId): ?>
  <div class="card p-6">
    <div class="card-title mb-5">Top links</div>
    <?= breakdown($links, fn($k) => '<span class="font-mono text-[12px]">/go/' . e($k) . '</span>') ?>
  </div>
  <?php endif; ?>
  <div class="card p-6">
    <div class="card-title mb-5">Redirect modes</div>
    <?= breakdown($modes, fn($k) => mode_badge($k)) ?>
  </div>
  <div class="card p-6">
    <div class="card-title mb-5">Hour of day</div>
    <div class="flex items-end gap-[3px] h-28">
      <?php for ($h = 0; $h < 24; $h++): $c = (int) ($hourMap[$h] ?? 0); ?>
        <div class="group relative flex-1 h-full flex items-end">
          <div class="w-full rounded-t-[2px] <?= $c ? 'bg-violet-500/70 group-hover:bg-violet-400' : 'bg-white/[.04]' ?>" style="height:<?= $c ? max(4, $c / $hourMax * 100) : 2 ?>%"></div>
          <div class="chart-tip"><?= sprintf('%02d:00', $h) ?><b class="text-white ml-1.5"><?= $c ?></b></div>
        </div>
      <?php endfor; ?>
    </div>
    <div class="flex justify-between text-[10.5px] text-zinc-600 mt-2"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
  </div>
</div>
