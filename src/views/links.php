<?php
echo page_header('Links', 'Create, manage and copy your cloaked redirect links.');
$tabs = ['all' => ['All', (int) $counts['a']], 'active' => ['Active', (int) $counts['act']], 'paused' => ['Paused', (int) $counts['a'] - (int) $counts['act']]];
$back = 'admin/links' . ($status !== 'all' ? '?status=' . $status : '');
?>
<div class="card overflow-hidden">
  <div class="px-4 sm:px-5 py-3.5 border-b border-line flex flex-wrap items-center gap-3 justify-between">
    <div class="seg">
      <?php foreach ($tabs as $k => [$label, $n]): ?>
        <a href="<?= e(url('admin/links' . ($k !== 'all' ? '?status=' . $k : ''))) ?>" class="seg-item <?= $status === $k ? 'seg-item-active' : '' ?>"><?= e($label) ?> <span class="text-zinc-500 ml-1"><?= $n ?></span></a>
      <?php endforeach; ?>
    </div>
    <div class="relative">
      <span class="absolute left-3 top-1/2 -translate-y-1/2 text-zinc-500"><?= icon('search', 14) ?></span>
      <input id="q" placeholder="Search slug, URL, tag, campaign…" class="input input-sm !pl-9 w-72">
    </div>
  </div>

  <?php if (!$links): ?>
    <div class="py-16 text-center">
      <div class="w-12 h-12 mx-auto rounded-xl bg-white/[.04] border border-line grid place-items-center text-zinc-400 mb-4"><?= icon('link', 20) ?></div>
      <div class="text-white font-medium">No links here yet</div>
      <p class="text-sm text-zinc-500 mt-1 mb-5">Create your first cloaked redirect with referrer control.</p>
      <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary btn-sm"><?= icon('plus', 14) ?>Create link</a>
    </div>
  <?php else: ?>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead>
        <tr>
          <th>Link</th><th>Destination</th><th>Referrer</th><th>Labels</th>
          <th class="text-right">7d</th><th class="text-right">Total</th><th>Status</th><th></th>
        </tr>
      </thead>
      <tbody id="rows">
      <?php foreach ($links as $l):
        $search = strtolower($l['slug'] . ' ' . $l['target_url'] . ' ' . $l['tags'] . ' ' . $l['campaign'] . ' ' . $l['notes']); ?>
        <tr class="<?= $l['active'] ? '' : 'opacity-60' ?>" data-s="<?= e($search) ?>">
          <td class="whitespace-nowrap">
            <div class="flex items-center gap-1.5">
              <a href="<?= e(url('admin/links/edit?id=' . (int) $l['id'])) ?>" class="font-mono text-[13px] text-white hover:text-indigo-300">/go/<?= e($l['slug']) ?></a>
              <button data-copy="<?= e(short_url($l['slug'])) ?>" class="icon-btn icon-btn-sm" title="Copy short link"><?= icon('copy', 13) ?></button>
            </div>
            <?php if ($l['notes']): ?><div class="text-[11px] text-zinc-500 mt-0.5 max-w-[200px] truncate" title="<?= e($l['notes']) ?>"><?= e($l['notes']) ?></div><?php endif; ?>
          </td>
          <td class="max-w-[280px]">
            <div class="truncate text-zinc-400 font-mono text-xs" title="<?= e($l['target_url']) ?>"><?= e(preg_replace('#^https?://#', '', $l['target_url'])) ?></div>
            <div class="flex gap-2 mt-1 text-[10.5px] text-zinc-600">
              <?php if ($l['passthrough']): ?><span>↪ passthrough</span><?php endif; ?>
              <?php if ($l['append_params']): ?><span>+ params</span><?php endif; ?>
              <?php if ($l['strip_params']): ?><span>✂ strip</span><?php endif; ?>
            </div>
          </td>
          <td class="whitespace-nowrap"><?= referrer_summary($l) ?></td>
          <td>
            <div class="flex flex-wrap gap-1 max-w-[200px]">
              <?php if ($l['campaign']): ?><span class="badge badge-indigo"><?= e($l['campaign']) ?></span><?php endif; ?>
              <?php foreach (csv_list($l['tags']) as $tg): ?><span class="badge badge-zinc">#<?= e($tg) ?></span><?php endforeach; ?>
            </div>
          </td>
          <td class="text-right tabular-nums text-zinc-400"><?= number_format((int) $l['c7']) ?></td>
          <td class="text-right tabular-nums text-white font-medium"><?= number_format((int) $l['clicks']) ?></td>
          <td>
            <form method="post" action="<?= e(url('admin/links/toggle')) ?>"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
              <button class="switch <?= $l['active'] ? 'switch-on' : '' ?>" title="<?= $l['active'] ? 'Active — click to pause' : 'Paused — click to activate' ?>"><span></span></button>
            </form>
          </td>
          <td class="whitespace-nowrap text-right">
            <div class="inline-flex items-center gap-0.5">
              <a href="<?= e(url('admin/analytics?link=' . (int) $l['id'])) ?>" class="icon-btn" title="Analytics"><?= icon('chart', 15) ?></a>
              <a href="<?= e(url('admin/links/edit?id=' . (int) $l['id'])) ?>" class="icon-btn" title="Edit"><?= icon('edit', 15) ?></a>
              <a href="<?= e(url('admin/links/new?dup=' . (int) $l['id'])) ?>" class="icon-btn" title="Duplicate"><?= icon('duplicate', 15) ?></a>
              <form method="post" action="<?= e(url('admin/links/delete')) ?>" data-confirm="Delete /go/<?= e($l['slug']) ?> and all its click logs?"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                <button class="icon-btn hover:!text-red-400" title="Delete"><?= icon('trash', 15) ?></button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div id="noMatch" class="hidden py-10 text-center text-sm text-zinc-500">No links match your search.</div>
  </div>
  <?php endif; ?>
</div>

<script>
const q=document.getElementById('q');
q&&q.addEventListener('input',()=>{const v=q.value.toLowerCase().trim();let n=0;document.querySelectorAll('#rows tr').forEach(r=>{const s=!v||r.dataset.s.includes(v);r.style.display=s?'':'none';if(s)n++;});const nm=document.getElementById('noMatch');nm&&nm.classList.toggle('hidden',n>0);});
</script>
