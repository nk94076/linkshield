<?php
$isEdit = (int) $link['id'] > 0;
$err = fn($k) => isset($errors[$k]) ? '<p class="text-xs text-red-400 mt-1.5">' . e($errors[$k]) . '</p>' : '';
$modeHelp = [
    'header302' => 'Fastest. Server 302 with Referrer-Policy: no-referrer. Most browsers strip the referrer.',
    'header307' => 'Same as 302 but preserves request method. Use if you forward POSTs (rare).',
    'meta'      => 'Blank HTML page with <meta name=referrer content=no-referrer> + meta refresh. Works without JS.',
    'js'        => 'Blank page using window.location.replace() + no-referrer meta (back button skips the bridge). Meta fallback for no-JS.',
];
?>
<div class="max-w-4xl">
  <a href="<?= e(url('admin')) ?>" class="text-xs text-zinc-500 hover:text-zinc-300">← Back to links</a>
  <h1 class="text-2xl font-semibold text-white tracking-tight mt-2 mb-6"><?= $isEdit ? 'Edit /go/' . e($link['slug']) : 'Create redirect link' ?></h1>

  <form method="post" action="<?= e(url('admin/links/save')) ?>" id="linkForm" class="space-y-5">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $link['id'] ?>">

    <!-- Destination -->
    <section class="card p-6 space-y-5">
      <div class="text-sm font-medium text-white">Destination</div>
      <div>
        <label class="lbl">Target URL *</label>
        <input name="target_url" class="inp font-mono" placeholder="https://example.com/offer?aff=123" value="<?= e($link['target_url']) ?>" required>
        <?= $err('target_url') ?>
      </div>
      <div class="grid sm:grid-cols-2 gap-5">
        <div>
          <label class="lbl">Slug</label>
          <div class="flex items-stretch">
            <span class="inline-flex items-center px-3 rounded-l-[9px] border border-r-0 border-[#26262d] bg-[#141418] text-xs text-zinc-500 font-mono">/go/</span>
            <input name="slug" class="inp !rounded-l-none font-mono" placeholder="auto-generate" value="<?= e($link['slug']) ?>" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,63}">
          </div>
          <?= $err('slug') ?>
          <p class="hint">Leave empty for a random 6-char slug.</p>
        </div>
        <div class="flex items-center gap-6 pt-6">
          <label class="flex items-center gap-2 text-sm text-zinc-300 cursor-pointer">
            <input type="checkbox" name="active" class="w-4 h-4 accent-emerald-500" <?= $link['active'] ? 'checked' : '' ?>> Active
          </label>
        </div>
      </div>
    </section>

    <!-- Referrer mode -->
    <section class="card p-6 space-y-4">
      <div class="text-sm font-medium text-white">Referrer hiding mode</div>
      <div class="grid sm:grid-cols-2 gap-3">
        <?php foreach (REDIRECT_MODES as $k => $label): ?>
          <label class="relative flex gap-3 p-4 rounded-xl border cursor-pointer transition border-[#26262d] hover:border-zinc-600 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-500/[.06]">
            <input type="radio" name="mode" value="<?= e($k) ?>" class="mt-0.5 accent-indigo-500" <?= $link['mode'] === $k ? 'checked' : '' ?>>
            <div>
              <div class="text-sm text-white font-medium"><?= e($label) ?></div>
              <div class="text-xs text-zinc-500 mt-1 leading-relaxed"><?= e($modeHelp[$k]) ?></div>
            </div>
          </label>
        <?php endforeach; ?>
      </div>
      <?= $err('mode') ?>
      <label class="flex items-start gap-3 p-4 rounded-xl border border-[#26262d] cursor-pointer has-[:checked]:border-pink-500/60 has-[:checked]:bg-pink-500/[.05]">
        <input type="checkbox" name="double_hop" class="mt-0.5 w-4 h-4 accent-pink-500" <?= $link['double_hop'] ? 'checked' : '' ?>>
        <div>
          <div class="text-sm text-white font-medium">Double-hop</div>
          <div class="text-xs text-zinc-500 mt-1">Adds an intermediate blank page (<span class="font-mono">/hop</span>, HMAC-signed, expires in <?= (int) cfg('hop_ttl', 120) ?>s) before the destination. Destination sees no referrer, or at most your own domain on old browsers.</div>
        </div>
      </label>
    </section>

    <!-- Params -->
    <section class="card p-6 space-y-5">
      <div class="text-sm font-medium text-white">Parameter passthrough &amp; cleanup</div>
      <label class="flex items-center gap-2 text-sm text-zinc-300 cursor-pointer">
        <input type="checkbox" name="passthrough" class="w-4 h-4 accent-indigo-500" <?= $link['passthrough'] ? 'checked' : '' ?>>
        Forward incoming query params (e.g. <span class="font-mono text-xs text-zinc-400">?subid=…&amp;clickid=…</span>) to the destination
      </label>
      <div>
        <label class="lbl">Append static params</label>
        <input name="append_params" class="inp font-mono" placeholder="utm_source=telegram&utm_campaign=diwali&clickref=tg01" value="<?= e($link['append_params']) ?>">
        <?= $err('append_params') ?>
        <p class="hint">Merge order: target URL params → these → incoming params (later ones override same key).</p>
      </div>
      <div>
        <label class="lbl">Strip params before forwarding</label>
        <input name="strip_params" class="inp font-mono" placeholder="fbclid, gclid, utm_*" value="<?= e($link['strip_params']) ?>">
        <?= $err('strip_params') ?>
        <p class="hint">Comma separated. Prefix wildcard supported (<span class="font-mono">utm_*</span>). Global list from config also applies: <span class="font-mono text-zinc-400"><?= e(implode(', ', (array) cfg('global_strip_params', [])) ?: 'none') ?></span></p>
      </div>

      <!-- Live tester -->
      <div class="rounded-xl border border-dashed border-[#2a2a31] p-4 bg-black/20">
        <div class="flex flex-wrap items-end gap-3">
          <div class="flex-1 min-w-[240px]">
            <label class="lbl">Test: simulate incoming query</label>
            <input id="sample" class="inp font-mono !py-1.5" value="subid=abc123&clickid=xyz&fbclid=IwAR0test">
          </div>
          <button type="button" id="previewBtn" class="btn btn-ghost">Preview final URL</button>
        </div>
        <div id="previewOut" class="mt-3 hidden">
          <div class="flex items-start gap-2">
            <code class="flex-1 text-xs font-mono text-emerald-300 break-all bg-black/30 rounded-md px-3 py-2"></code>
            <button type="button" class="btn btn-ghost !px-2 !py-1.5" id="copyPrev">Copy</button>
          </div>
        </div>
      </div>
    </section>

    <!-- Labels -->
    <section class="card p-6 space-y-5">
      <div class="text-sm font-medium text-white">Labels &amp; notes</div>
      <div class="grid sm:grid-cols-2 gap-5">
        <div>
          <label class="lbl">Campaign label</label>
          <input name="campaign" class="inp" placeholder="Diwali Sale – Awin" value="<?= e($link['campaign']) ?>">
        </div>
        <div>
          <label class="lbl">Tags</label>
          <input name="tags" class="inp" placeholder="awin, telegram, fashion" value="<?= e($link['tags']) ?>">
        </div>
      </div>
      <div>
        <label class="lbl">Notes</label>
        <textarea name="notes" rows="3" class="inp" placeholder="Internal notes…"><?= e($link['notes']) ?></textarea>
      </div>
    </section>

    <div class="flex items-center gap-3 pb-10">
      <button class="btn btn-primary !px-5 !py-2.5"><?= $isEdit ? 'Save changes' : 'Create link' ?></button>
      <a href="<?= e(url('admin')) ?>" class="btn btn-ghost !py-2.5">Cancel</a>
      <?php if ($isEdit): ?>
        <button type="button" data-copy="<?= e(short_url($link['slug'])) ?>" class="btn btn-ghost !py-2.5 ml-auto">Copy short link</button>
      <?php endif; ?>
    </div>
  </form>
</div>

<script>
document.getElementById('previewBtn').addEventListener('click', async () => {
  const f = new FormData(document.getElementById('linkForm'));
  f.append('sample_query', document.getElementById('sample').value);
  const out = document.getElementById('previewOut'), code = out.querySelector('code');
  try {
    const r = await fetch(<?= json_encode(url('admin/preview')) ?>, {method:'POST', body:f, credentials:'same-origin'});
    const j = await r.json();
    code.textContent = j.ok ? j.url : j.error;
    code.className = 'flex-1 text-xs font-mono break-all bg-black/30 rounded-md px-3 py-2 ' + (j.ok ? 'text-emerald-300' : 'text-red-400');
  } catch (e) { code.textContent = 'Preview failed.'; }
  out.classList.remove('hidden');
});
document.getElementById('copyPrev').addEventListener('click', () => copyText(document.querySelector('#previewOut code').textContent));
</script>
