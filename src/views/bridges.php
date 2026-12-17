<?php
$err = fn($k) => isset($errors[$k]) ? '<p class="text-xs text-red-400 mt-1.5">' . e($errors[$k]) . '</p>' : '';
$isEdit = (int) ($old['id'] ?? 0) > 0;
$builtinPolicy = (string) setting('builtin_bridge_policy', 'origin');
echo page_header('Referrer bridges', 'Websites that can appear as the referrer for your "Custom referrer" links.');
?>
<!-- How it works -->
<div class="card p-6 mb-6">
  <div class="card-title mb-4">How custom referrer works</div>
  <div class="grid md:grid-cols-3 gap-4">
    <?php foreach ([
        ['1', 'Add your website', 'Enter the URL where the bridge file will live, e.g. https://yourblog.com/go.php'],
        ['2', 'Upload the bridge file', 'Download the generated .php file and upload it to that exact path on your site. Then press Test.'],
        ['3', 'Pick it on a link', 'In a link, choose "Custom referrer" → your bridge. Destinations now see your website as the referrer.'],
    ] as [$n, $t, $d]): ?>
      <div class="flex gap-3">
        <span class="step shrink-0"><?= $n ?></span>
        <div><div class="text-sm text-white font-medium"><?= e($t) ?></div><div class="text-[12.5px] text-zinc-500 mt-1 leading-relaxed"><?= e($d) ?></div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="mt-5 text-[12px] text-zinc-500 leading-relaxed border-t border-line pt-4">
    Browsers don't allow faking the Referer header to a site you don't control — the referrer is always the last page the visitor was on.
    Bridges work because the visitor really passes through your website. Each bridge only accepts links signed with its own secret, so it can't be misused as an open redirect.
  </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
  <div class="xl:col-span-2 space-y-4">
    <!-- Built-in -->
    <div class="card p-5">
      <div class="flex flex-wrap items-start gap-4 justify-between">
        <div class="flex gap-3 min-w-0">
          <span class="w-10 h-10 rounded-lg bg-indigo-500/10 border border-indigo-500/20 text-indigo-300 grid place-items-center shrink-0"><?= icon('shield', 18) ?></span>
          <div class="min-w-0">
            <div class="flex items-center gap-2"><span class="text-white font-medium text-sm">Built-in bridge</span><span class="badge badge-emerald"><?= icon('check', 10) ?> Ready</span></div>
            <div class="font-mono text-xs text-zinc-500 mt-1 truncate"><?= e(base_url()) ?>/b</div>
            <div class="text-[11.5px] text-zinc-500 mt-1">No setup needed · used by <?= (int) $builtinUsed ?> link(s)</div>
          </div>
        </div>
        <form method="post" action="<?= e(url('admin/bridges/builtin')) ?>" class="flex items-center gap-2"><?= csrf_field() ?>
          <select name="policy" class="input input-sm w-64">
            <?php foreach (BRIDGE_POLICIES as $k => $v): ?><option value="<?= e($k) ?>" <?= $builtinPolicy === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
          </select>
          <button class="btn btn-secondary btn-sm">Save</button>
        </form>
      </div>
    </div>

    <?php if (!$bridges): ?>
      <div class="card py-12 text-center">
        <div class="w-12 h-12 mx-auto rounded-xl bg-white/[.04] border border-line grid place-items-center text-zinc-400 mb-4"><?= icon('bridge', 20) ?></div>
        <div class="text-white font-medium">No website bridges yet</div>
        <p class="text-sm text-zinc-500 mt-1">Add your first website using the form.</p>
      </div>
    <?php endif; ?>

    <?php foreach ($bridges as $b):
      $checked = $b['last_check_at'] !== ''; ?>
      <div class="card p-5">
        <div class="flex flex-wrap items-start gap-4 justify-between">
          <div class="flex gap-3 min-w-0 flex-1">
            <span class="w-10 h-10 rounded-lg bg-white/[.04] border border-line text-zinc-300 grid place-items-center shrink-0"><?= icon('globe', 18) ?></span>
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-white font-medium text-sm"><?= e($b['name']) ?></span>
                <?php if ($b['last_check_ok']): ?><span class="badge badge-emerald"><?= icon('check', 10) ?> Verified</span>
                <?php elseif ($checked): ?><span class="badge badge-red"><?= icon('x', 10) ?> Failed</span>
                <?php else: ?><span class="badge badge-amber">Not tested</span><?php endif; ?>
                <span class="badge badge-zinc"><?= $b['policy'] === 'origin' ? 'Domain only' : 'Full URL' ?></span>
              </div>
              <div class="font-mono text-xs text-zinc-400 mt-1 break-all"><?= e($b['bridge_url']) ?></div>
              <div class="text-[11.5px] text-zinc-500 mt-1">Used by <?= (int) $b['used'] ?> link(s)<?= $checked ? ' · last test ' . e(time_ago($b['last_check_at'])) : '' ?></div>
              <?php if ($b['last_check_msg'] !== ''): ?><div class="text-[11.5px] mt-1 <?= $b['last_check_ok'] ? 'text-emerald-400/80' : 'text-red-400/90' ?>"><?= e($b['last_check_msg']) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="flex items-center gap-1.5">
            <a href="<?= e(url('admin/bridges/download?id=' . (int) $b['id'])) ?>" class="btn btn-secondary btn-sm"><?= icon('download', 14) ?>File</a>
            <form method="post" action="<?= e(url('admin/bridges/check')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
              <button class="btn btn-secondary btn-sm"><?= icon('activity', 14) ?>Test</button></form>
            <a href="<?= e(url('admin/bridges?edit=' . (int) $b['id'])) ?>" class="icon-btn" title="Edit"><?= icon('edit', 15) ?></a>
            <form method="post" action="<?= e(url('admin/bridges/delete')) ?>" data-confirm="Delete bridge &quot;<?= e($b['name']) ?>&quot;? Links using it will switch to no-referrer."><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int) $b['id'] ?>"><button class="icon-btn hover:!text-red-400" title="Delete"><?= icon('trash', 15) ?></button></form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Form -->
  <form method="post" action="<?= e(url('admin/bridges/save')) ?>" class="card p-6 xl:sticky xl:top-24">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?>">
    <div class="card-title"><?= $isEdit ? 'Edit bridge' : 'Add website bridge' ?></div>
    <div class="card-sub mb-5"><?= $isEdit ? 'Changing the policy requires re-uploading the file.' : 'A secret is generated automatically.' ?></div>

    <label class="label">Name</label>
    <input name="name" class="input" placeholder="My blog" value="<?= e($old['name'] ?? '') ?>" required>
    <?= $err('name') ?>

    <label class="label mt-4">Bridge file URL</label>
    <input name="bridge_url" class="input font-mono" placeholder="https://yourblog.com/go.php" value="<?= e($old['bridge_url'] ?? '') ?>" required>
    <?= $err('bridge_url') ?>
    <p class="hint">Must be a PHP-enabled site. HTTPS recommended. Any file name ending in .php works.</p>

    <label class="label mt-4">What the destination sees</label>
    <div class="space-y-2">
      <?php foreach (BRIDGE_POLICIES as $k => $v): ?>
        <label class="radio-row">
          <input type="radio" name="policy" value="<?= e($k) ?>" class="accent-indigo-500 mt-0.5" <?= ($old['policy'] ?? 'origin') === $k ? 'checked' : '' ?>>
          <div><div class="text-[13px] text-white font-medium"><?= e($v) ?></div>
            <div class="text-[11.5px] text-zinc-500 mt-0.5"><?= $k === 'origin' ? 'Recommended. Clean referrer, nothing else leaked.' : 'Sends the full bridge URL including its signed query string.' ?></div></div>
        </label>
      <?php endforeach; ?>
    </div>
    <?= $err('policy') ?>

    <div class="flex gap-2 mt-6">
      <button class="btn btn-primary flex-1 justify-center"><?= $isEdit ? 'Save bridge' : 'Add bridge' ?></button>
      <?php if ($isEdit): ?><a href="<?= e(url('admin/bridges')) ?>" class="btn btn-secondary">Cancel</a><?php endif; ?>
    </div>
  </form>
</div>
