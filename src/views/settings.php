<?php
echo page_header('Settings', 'Account, redirect defaults and data retention.');
$fmtBytes = fn(int $b) => $b > 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB';
?>
<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
  <div class="xl:col-span-2 space-y-6">

    <!-- Account -->
    <form method="post" action="<?= e(url('admin/settings/account')) ?>" class="card p-6" autocomplete="off">
      <?= csrf_field() ?>
      <div class="card-title">Account</div>
      <div class="card-sub mb-5">Change your username and password. Other sessions will be signed out.</div>
      <?php if (!empty($errors['account'])): ?>
        <div class="flash flash-err"><span class="text-red-400 shrink-0 mt-px"><?= icon('x', 16) ?></span><?= e($errors['account']) ?></div>
      <?php endif; ?>
      <div class="grid sm:grid-cols-2 gap-5">
        <div>
          <label class="label">Username</label>
          <input name="username" class="input" value="<?= e(current_admin_user()) ?>" required autocomplete="username">
        </div>
        <div>
          <label class="label">Current password <span class="text-red-400">*</span></label>
          <input name="current_password" type="password" class="input" required autocomplete="current-password">
        </div>
        <div>
          <label class="label">New password</label>
          <input name="new_password" type="password" class="input" minlength="10" autocomplete="new-password" placeholder="Leave empty to keep current">
          <p class="hint">At least 10 characters.</p>
        </div>
        <div>
          <label class="label">Confirm new password</label>
          <input name="confirm_password" type="password" class="input" autocomplete="new-password">
        </div>
      </div>
      <div class="mt-6"><button class="btn btn-primary">Update account</button></div>
    </form>

    <!-- General -->
    <form method="post" action="<?= e(url('admin/settings/general')) ?>" class="card p-6">
      <?= csrf_field() ?>
      <div class="card-title">Redirect defaults</div>
      <div class="card-sub mb-5">Applied to new links and to every redirect.</div>
      <div class="grid sm:grid-cols-2 gap-5">
        <div>
          <label class="label">Default redirect method</label>
          <select name="default_mode" class="input">
            <?php foreach (REDIRECT_MODES as $k => $v): ?><option value="<?= e($k) ?>" <?= setting('default_mode', 'header302') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="label">Signed link lifetime (seconds)</label>
          <input name="hop_ttl" type="number" min="30" max="3600" class="input" value="<?= (int) setting('hop_ttl', 120) ?>">
          <p class="hint">How long /hop and bridge links stay valid.</p>
        </div>
        <div class="sm:col-span-2">
          <label class="label">Global strip params</label>
          <input name="global_strip_params" class="input font-mono" value="<?= e(implode(', ', (array) setting('global_strip_params', []))) ?>" placeholder="fbclid, mc_eid, _hsenc">
          <p class="hint">Removed from every link before forwarding. Wildcards like <span class="font-mono">utm_*</span> work.</p>
        </div>
        <div>
          <label class="label">Keep click logs for (days)</label>
          <input name="log_retention_days" type="number" min="0" max="3650" class="input" value="<?= (int) setting('log_retention_days', 90) ?>">
          <p class="hint">0 = keep forever.</p>
        </div>
      </div>
      <div class="mt-6"><button class="btn btn-primary">Save settings</button></div>
    </form>

    <!-- Danger -->
    <div class="card p-6 border-red-900/40">
      <div class="card-title text-red-300">Danger zone</div>
      <div class="card-sub mb-5">Permanently delete all click logs and reset counters. Links are kept.</div>
      <form method="post" action="<?= e(url('admin/settings/clear')) ?>" data-confirm="Delete ALL click logs permanently? This cannot be undone."><?= csrf_field() ?>
        <button class="btn btn-danger"><?= icon('trash', 14) ?>Clear all click logs</button>
      </form>
    </div>
  </div>

  <!-- System -->
  <div class="card p-6 xl:sticky xl:top-24">
    <div class="card-title mb-5">System</div>
    <dl class="space-y-3.5 text-[13px]">
      <?php foreach ([
          'Version' => 'v' . $info['version'],
          'PHP' => $info['php'],
          'Database' => 'SQLite · ' . $fmtBytes((int) $info['db_size']),
          'Logged clicks' => number_format($info['clicks']),
          'Public URL' => $info['base'],
      ] as $k => $v): ?>
        <div class="flex justify-between gap-4"><dt class="text-zinc-500"><?= e($k) ?></dt><dd class="text-zinc-200 text-right break-all <?= $k === 'Public URL' ? 'font-mono text-xs' : '' ?>"><?= e($v) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <div class="mt-6 pt-5 border-t border-line text-[12px] text-zinc-500 leading-relaxed">
      Settings here override <span class="font-mono">config.php</span>. Your password is stored as an Argon2id/bcrypt hash in the database.
    </div>
  </div>
</div>
