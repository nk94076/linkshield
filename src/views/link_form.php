<?php
$isEdit = (int) $link['id'] > 0;
$err = fn($k) => isset($errors[$k]) ? '<p class="text-xs text-red-400 mt-1.5">' . e($errors[$k]) . '</p>' : '';
$methodHelp = [
    'header302' => 'Fastest. Server redirect with Referrer-Policy: no-referrer.',
    'header307' => 'Like 302 but keeps the request method (rare).',
    'meta'      => 'Blank page + no-referrer meta + meta refresh. Works without JS.',
    'js'        => 'Blank page + location.replace(). Back button skips it.',
];
$refMode = $link['ref_mode'] ?? 'none';
$selfHost = parse_url(base_url(), PHP_URL_HOST) ?: 'this domain';
$shortBase = base_url() . '/go/';
echo page_header($isEdit ? 'Edit link' : 'Create link', $isEdit ? '/go/' . $link['slug'] : 'Set the destination, choose how the referrer is handled, and publish.',
    '<a href="' . e(url('admin/links')) . '" class="btn btn-secondary btn-sm">Cancel</a>');
?>
<form method="post" action="<?= e(url('admin/links/save')) ?>" id="linkForm" class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $link['id'] ?>">

  <div class="xl:col-span-2 space-y-5">
    <!-- Destination -->
    <section class="card p-6">
      <div class="section-head"><span class="step">1</span><div><div class="card-title">Destination</div><div class="card-sub">Where visitors end up.</div></div></div>
      <label class="label">Target URL <span class="text-red-400">*</span></label>
      <input name="target_url" id="target_url" class="input font-mono" placeholder="https://example.com/offer?aff=123" value="<?= e($link['target_url']) ?>" required>
      <?= $err('target_url') ?>
      <div class="grid sm:grid-cols-2 gap-5 mt-5">
        <div>
          <label class="label">Slug</label>
          <div class="flex">
            <span class="input-addon">/go/</span>
            <input name="slug" id="slug" class="input !rounded-l-none font-mono" placeholder="auto-generate" value="<?= e($link['slug']) ?>" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,63}">
          </div>
          <?= $err('slug') ?>
          <p class="hint">Leave empty for a random 6-character slug.</p>
        </div>
        <div>
          <label class="label">Status</label>
          <label class="flex items-center gap-3 h-[42px] cursor-pointer select-none">
            <input type="checkbox" name="active" class="peer sr-only" <?= $link['active'] ? 'checked' : '' ?>>
            <span class="switch peer-checked:switch-on"><span></span></span>
            <span class="text-sm text-zinc-300">Active — link redirects visitors</span>
          </label>
        </div>
      </div>
    </section>

    <!-- Referrer -->
    <section class="card p-6">
      <div class="section-head"><span class="step">2</span><div><div class="card-title">Referrer</div><div class="card-sub">What the destination site sees as the traffic source.</div></div></div>

      <div class="grid sm:grid-cols-2 gap-3">
        <label class="choice">
          <input type="radio" name="ref_mode" value="none" class="sr-only peer" <?= $refMode !== 'custom' ? 'checked' : '' ?>>
          <div class="choice-box">
            <div class="flex items-center gap-2.5"><span class="choice-ic"><?= icon('eye-off', 16) ?></span><span class="text-white font-medium text-sm">No referrer</span></div>
            <p class="text-xs text-zinc-500 mt-2 leading-relaxed">Destination sees <b class="text-zinc-300">no source</b> (direct traffic). Original page stays private.</p>
          </div>
        </label>
        <label class="choice">
          <input type="radio" name="ref_mode" value="custom" class="sr-only peer" <?= $refMode === 'custom' ? 'checked' : '' ?>>
          <div class="choice-box">
            <div class="flex items-center gap-2.5"><span class="choice-ic"><?= icon('globe', 16) ?></span><span class="text-white font-medium text-sm">Custom referrer</span></div>
            <p class="text-xs text-zinc-500 mt-2 leading-relaxed">Destination sees <b class="text-zinc-300">your website</b> as the referrer, via a bridge page.</p>
          </div>
        </label>
      </div>

      <!-- No-referrer options -->
      <div id="panel-none" class="mt-6 <?= $refMode === 'custom' ? 'hidden' : '' ?>">
        <label class="label">Redirect method</label>
        <div class="grid sm:grid-cols-2 gap-2.5">
          <?php foreach (REDIRECT_MODES as $k => $label): ?>
            <label class="radio-row">
              <input type="radio" name="mode" value="<?= e($k) ?>" class="accent-indigo-500 mt-0.5" <?= $link['mode'] === $k ? 'checked' : '' ?>>
              <div><div class="text-[13px] text-white font-medium"><?= e($label) ?></div><div class="text-[11.5px] text-zinc-500 mt-0.5"><?= e($methodHelp[$k]) ?></div></div>
            </label>
          <?php endforeach; ?>
        </div>
        <?= $err('mode') ?>
        <label class="radio-row mt-3">
          <input type="checkbox" name="double_hop" class="accent-pink-500 mt-0.5" <?= $link['double_hop'] ? 'checked' : '' ?>>
          <div><div class="text-[13px] text-white font-medium">Double-hop</div>
            <div class="text-[11.5px] text-zinc-500 mt-0.5">Extra blank hop through a signed <span class="font-mono">/hop</span> page (expires in <?= (int) setting('hop_ttl', 120) ?>s) before the destination.</div></div>
        </label>
      </div>

      <!-- Custom referrer options -->
      <div id="panel-custom" class="mt-6 <?= $refMode === 'custom' ? '' : 'hidden' ?>">
        <label class="label">Referrer website (bridge)</label>
        <select name="bridge_id" class="input">
          <option value="0" <?= (int) $link['bridge_id'] === 0 ? 'selected' : '' ?>><?= e(Bridge::builtinLabel()) ?></option>
          <?php foreach ($bridges as $b): ?>
            <option value="<?= (int) $b['id'] ?>" <?= (int) $link['bridge_id'] === (int) $b['id'] ? 'selected' : '' ?>>
              <?= e($b['name']) ?> — <?= e(parse_url($b['bridge_url'], PHP_URL_HOST)) ?><?= $b['last_check_ok'] ? '' : ' (not verified)' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?= $err('bridge_id') ?>
        <div class="mt-3 rounded-lg border border-line bg-white/[.02] p-3.5 text-[12px] text-zinc-400 leading-relaxed">
          Flow: <span class="font-mono text-zinc-300">/go/slug</span> → bridge page on the selected website → destination.
          The destination receives the bridge website as its referrer.
          <?php if (!$bridges): ?>
            <br>Want <b class="text-zinc-200">your own website</b> to show as referrer? <a href="<?= e(url('admin/bridges')) ?>" class="text-indigo-400 hover:text-indigo-300">Add a referrer bridge →</a>
          <?php else: ?>
            <a href="<?= e(url('admin/bridges')) ?>" class="text-indigo-400 hover:text-indigo-300 ml-1">Manage bridges →</a>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- Params -->
    <section class="card p-6">
      <div class="section-head"><span class="step">3</span><div><div class="card-title">Parameters</div><div class="card-sub">Pass through, append, and clean up query parameters.</div></div></div>
      <label class="flex items-center gap-2.5 text-sm text-zinc-300 cursor-pointer mb-5">
        <input type="checkbox" name="passthrough" class="accent-indigo-500 w-4 h-4" <?= $link['passthrough'] ? 'checked' : '' ?>>
        Forward incoming params (e.g. <span class="font-mono text-xs text-zinc-400">?subid=…&amp;clickid=…</span>) to the destination
      </label>
      <div class="grid sm:grid-cols-2 gap-5">
        <div>
          <label class="label">Append static params</label>
          <input name="append_params" class="input font-mono" placeholder="utm_source=telegram&clickref=tg01" value="<?= e($link['append_params']) ?>">
          <?= $err('append_params') ?>
        </div>
        <div>
          <label class="label">Strip params</label>
          <input name="strip_params" class="input font-mono" placeholder="fbclid, gclid, utm_*" value="<?= e($link['strip_params']) ?>">
          <?= $err('strip_params') ?>
        </div>
      </div>
      <p class="hint">Order: target URL → appended → incoming (later wins on the same key), then strip list. Global strip list: <span class="font-mono text-zinc-400"><?= e(implode(', ', (array) setting('global_strip_params', [])) ?: 'none') ?></span></p>

      <div class="mt-5 rounded-lg border border-dashed border-line-strong p-4 bg-black/20">
        <div class="flex flex-wrap items-end gap-3">
          <div class="flex-1 min-w-[220px]">
            <label class="label">Test with incoming query</label>
            <input id="sample" class="input input-sm font-mono" value="subid=abc123&clickid=xyz&fbclid=IwAR0test">
          </div>
          <button type="button" id="previewBtn" class="btn btn-secondary btn-sm">Preview final URL</button>
        </div>
        <div id="previewOut" class="mt-3 hidden">
          <div class="flex items-start gap-2">
            <code class="flex-1 text-xs font-mono text-emerald-300 break-all bg-black/40 rounded-md px-3 py-2"></code>
            <button type="button" class="icon-btn" id="copyPrev" title="Copy"><?= icon('copy', 14) ?></button>
          </div>
        </div>
      </div>
    </section>

    <!-- Labels -->
    <section class="card p-6">
      <div class="section-head"><span class="step">4</span><div><div class="card-title">Labels &amp; notes</div><div class="card-sub">For your own organisation — never sent to visitors.</div></div></div>
      <div class="grid sm:grid-cols-2 gap-5">
        <div><label class="label">Campaign</label><input name="campaign" class="input" placeholder="Diwali Sale – Awin" value="<?= e($link['campaign']) ?>"></div>
        <div><label class="label">Tags</label><input name="tags" class="input" placeholder="awin, telegram, fashion" value="<?= e($link['tags']) ?>"></div>
      </div>
      <label class="label mt-5">Notes</label>
      <textarea name="notes" rows="3" class="input" placeholder="Internal notes…"><?= e($link['notes']) ?></textarea>
    </section>
  </div>

  <!-- Summary -->
  <aside class="xl:sticky xl:top-24 space-y-4">
    <div class="card p-5">
      <div class="text-[12px] font-medium text-zinc-400 mb-2">Short link</div>
      <div class="flex items-center gap-2 rounded-lg bg-black/30 border border-line px-3 py-2.5">
        <span id="shortPreview" class="font-mono text-[13px] text-white truncate flex-1"><?= e($shortBase . ($link['slug'] ?: '…')) ?></span>
        <?php if ($isEdit): ?><button type="button" data-copy="<?= e(short_url($link['slug'])) ?>" class="icon-btn icon-btn-sm" title="Copy"><?= icon('copy', 13) ?></button><?php endif; ?>
      </div>
      <div class="mt-5 space-y-3 text-[12.5px]">
        <div class="flex justify-between gap-3"><span class="text-zinc-500">Referrer seen</span><span id="sumRef" class="text-zinc-200 text-right"></span></div>
        <div class="flex justify-between gap-3"><span class="text-zinc-500">Params</span><span class="text-zinc-200"><?= $link['passthrough'] ? 'Forwarded' : 'Not forwarded' ?></span></div>
        <?php if ($isEdit): ?><div class="flex justify-between gap-3"><span class="text-zinc-500">Total clicks</span><span class="text-zinc-200 tabular-nums"><?= number_format((int) ($link['clicks'] ?? 0)) ?></span></div><?php endif; ?>
      </div>
      <button class="btn btn-primary w-full justify-center mt-6"><?= $isEdit ? 'Save changes' : 'Create link' ?></button>
      <?php if ($isEdit): ?>
        <a href="<?= e(url('admin/analytics?link=' . (int) $link['id'])) ?>" class="btn btn-secondary w-full justify-center mt-2"><?= icon('chart', 14) ?>View analytics</a>
      <?php endif; ?>
    </div>
  </aside>
</form>

<script>
const f=document.getElementById('linkForm');
const selfHost=<?= json_encode($selfHost) ?>;
function syncRef(){
  const custom=f.querySelector('input[name=ref_mode]:checked').value==='custom';
  document.getElementById('panel-none').classList.toggle('hidden',custom);
  document.getElementById('panel-custom').classList.toggle('hidden',!custom);
  let txt='Nothing (direct)';
  if(custom){const s=f.querySelector('select[name=bridge_id]');const o=s.options[s.selectedIndex].text;txt=s.value==='0'?selfHost:o.split(' — ')[1]||o;}
  document.getElementById('sumRef').textContent=txt;
}
f.querySelectorAll('input[name=ref_mode]').forEach(r=>r.addEventListener('change',syncRef));
f.querySelector('select[name=bridge_id]').addEventListener('change',syncRef);
syncRef();
document.getElementById('slug').addEventListener('input',e=>{document.getElementById('shortPreview').textContent=<?= json_encode($shortBase) ?>+(e.target.value||'…');});
document.getElementById('previewBtn').addEventListener('click',async()=>{
  const fd=new FormData(f);fd.append('sample_query',document.getElementById('sample').value);
  const out=document.getElementById('previewOut'),code=out.querySelector('code');
  try{const r=await fetch(<?= json_encode(url('admin/preview')) ?>,{method:'POST',body:fd,credentials:'same-origin'});const j=await r.json();
    code.textContent=j.ok?j.url:j.error;code.classList.toggle('text-emerald-300',j.ok);code.classList.toggle('text-red-400',!j.ok);
  }catch(e){code.textContent='Preview failed.';}
  out.classList.remove('hidden');
});
document.getElementById('copyPrev').addEventListener('click',()=>copyText(document.querySelector('#previewOut code').textContent));
</script>
