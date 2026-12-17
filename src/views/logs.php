<?php
$devIcon = ['mobile' => '📱', 'tablet' => '📲', 'desktop' => '🖥️', 'bot' => '🤖', 'unknown' => '•'];
$csv = url('admin/logs/export' . ($slug !== '' ? '?slug=' . rawurlencode($slug) : ''));
?>
<div class="flex flex-wrap items-end justify-between gap-4 mb-6">
  <div>
    <h1 class="text-2xl font-semibold text-white tracking-tight">Click logs</h1>
    <p class="text-sm text-zinc-500 mt-1">Latest 500 clicks<?= $slug !== '' ? ' for /go/' . e($slug) : '' ?>. IPs are anonymized before storage.</p>
  </div>
  <div class="flex items-center gap-2">
    <form method="get" action="<?= e(url('admin/logs')) ?>" class="flex gap-2">
      <select name="slug" class="inp !w-48 !py-1.5" onchange="this.form.submit()">
        <option value="">All links</option>
        <?php foreach ($slugs as $s): ?><option value="<?= e($s) ?>" <?= $s === $slug ? 'selected' : '' ?>>/go/<?= e($s) ?></option><?php endforeach; ?>
      </select>
    </form>
    <a href="<?= e($csv) ?>" class="btn btn-ghost">Export CSV</a>
  </div>
</div>

<div class="card overflow-hidden">
  <?php if (!$rows): ?>
    <div class="p-12 text-center text-sm text-zinc-500">No clicks logged yet.</div>
  <?php else: ?>
  <div class="overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="text-left text-[11px] uppercase tracking-wider text-zinc-500 border-b border-white/[.06]">
          <th class="px-5 py-3 font-medium">Time</th>
          <th class="px-3 py-3 font-medium">Slug</th>
          <th class="px-3 py-3 font-medium">IP (anon)</th>
          <th class="px-3 py-3 font-medium">Country</th>
          <th class="px-3 py-3 font-medium">Device</th>
          <th class="px-3 py-3 font-medium">Mode</th>
          <th class="px-5 py-3 font-medium">Came from</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr class="border-b border-white/[.04] hover:bg-white/[.02]">
          <td class="px-5 py-2.5 whitespace-nowrap text-zinc-400 tabular-nums text-xs"><?= e($r['created_at']) ?></td>
          <td class="px-3 py-2.5 font-mono text-xs text-white">/<?= e($r['slug']) ?></td>
          <td class="px-3 py-2.5 font-mono text-xs text-zinc-400"><?= e($r['ip_anon'] ?: '—') ?></td>
          <td class="px-3 py-2.5 text-xs text-zinc-300"><?= e($r['country'] ?: '—') ?></td>
          <td class="px-3 py-2.5 text-xs text-zinc-300 capitalize"><?= $devIcon[$r['device']] ?? '•' ?> <?= e($r['device']) ?></td>
          <td class="px-3 py-2.5"><span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-white/[.04] border border-white/[.06] text-zinc-400"><?= e($r['mode']) ?></span></td>
          <td class="px-5 py-2.5 text-xs text-zinc-500 font-mono"><?= e($r['ref_host'] ?: 'direct') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<p class="text-xs text-zinc-600 mt-3">"Came from" = host of the incoming referrer (only logged internally — never forwarded to the destination).</p>
