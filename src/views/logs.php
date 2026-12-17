<?php
$csv = url('admin/logs/export' . ($slug !== '' ? '?slug=' . rawurlencode($slug) : ''));
echo page_header('Click logs', 'Latest 500 clicks' . ($slug !== '' ? ' for /go/' . $slug : '') . '. IPs are anonymized before storage.',
    '<a href="' . e($csv) . '" class="btn btn-secondary btn-sm">' . icon('download', 14) . 'Export CSV</a>');
?>
<div class="card overflow-hidden">
  <div class="px-5 py-3.5 border-b border-line flex items-center gap-3">
    <form method="get" action="<?= e(url('admin/logs')) ?>">
      <select name="slug" class="input input-sm w-60" onchange="this.form.submit()">
        <option value="">All links</option>
        <?php foreach ($slugs as $s): ?><option value="<?= e($s) ?>" <?= $s === $slug ? 'selected' : '' ?>>/go/<?= e($s) ?></option><?php endforeach; ?>
      </select>
    </form>
    <span class="text-xs text-zinc-500"><?= count($rows) ?> rows</span>
  </div>
  <?php if (!$rows): ?>
    <div class="py-16 text-center text-sm text-zinc-500">No clicks logged yet.</div>
  <?php else: ?>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>Time</th><th>Link</th><th>Country</th><th>Device</th><th>IP (anon)</th><th>Mode</th><th>Came from</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="whitespace-nowrap"><div class="text-zinc-300 text-xs tabular-nums"><?= e($r['created_at']) ?></div><div class="text-[11px] text-zinc-600"><?= e(time_ago($r['created_at'])) ?></div></td>
          <td class="font-mono text-xs text-white">/go/<?= e($r['slug']) ?></td>
          <td class="text-xs whitespace-nowrap"><span class="mr-1"><?= country_flag($r['country']) ?></span><?= e($r['country'] ?: '—') ?></td>
          <td class="text-xs"><?= device_label($r['device']) ?></td>
          <td class="font-mono text-xs text-zinc-400"><?= e($r['ip_anon'] ?: '—') ?></td>
          <td class="whitespace-nowrap"><?= mode_badge($r['mode']) ?></td>
          <td class="font-mono text-xs text-zinc-500"><?= e($r['ref_host'] ?: 'direct') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<p class="text-xs text-zinc-600 mt-3">"Came from" is the incoming referrer host — logged for you only, never forwarded to the destination.</p>
