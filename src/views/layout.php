<?php $flashes = take_flash(); $cur = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH); ?>
<!doctype html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title ?? 'LinkShield') ?> · LinkShield</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config = { darkMode: 'class', theme: { extend: {
  fontFamily: { sans: ['Inter','system-ui','sans-serif'], mono: ['JetBrains Mono','ui-monospace','monospace'] },
  colors: { ink: { 950:'#09090b', 900:'#0f0f12', 850:'#141418', 800:'#1c1c21', 700:'#2a2a31' } }
}}};
</script>
<style>
  body{background:#09090b}
  .card{background:linear-gradient(180deg,#121216 0%,#0e0e11 100%);border:1px solid #1f1f25;border-radius:14px}
  .inp{width:100%;background:#0c0c0f;border:1px solid #26262d;border-radius:9px;padding:.6rem .75rem;color:#fafafa;font-size:.875rem;outline:none;transition:.15s}
  .inp:focus{border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.18)}
  .btn{display:inline-flex;align-items:center;gap:.4rem;border-radius:9px;padding:.5rem .9rem;font-size:.8125rem;font-weight:500;transition:.15s;cursor:pointer;white-space:nowrap}
  .btn-primary{background:#fafafa;color:#09090b}.btn-primary:hover{background:#d4d4d8}
  .btn-ghost{border:1px solid #26262d;color:#d4d4d8}.btn-ghost:hover{background:#18181c;border-color:#34343c}
  .btn-danger{border:1px solid #3f1d22;color:#fca5a5}.btn-danger:hover{background:#2a1215}
  .lbl{display:block;font-size:.75rem;font-weight:500;color:#a1a1aa;margin-bottom:.4rem;letter-spacing:.01em}
  .hint{font-size:.72rem;color:#71717a;margin-top:.35rem}
  .grid-bg{background-image:radial-gradient(circle at 1px 1px,#1a1a1f 1px,transparent 0);background-size:22px 22px}
</style>
</head>
<body class="font-sans text-zinc-200 antialiased min-h-screen">
<div class="fixed inset-0 grid-bg opacity-60 pointer-events-none"></div>
<div class="fixed -top-40 left-1/2 -translate-x-1/2 w-[900px] h-[400px] bg-indigo-600/10 blur-3xl rounded-full pointer-events-none"></div>

<header class="relative border-b border-white/[.06] bg-ink-950/70 backdrop-blur sticky top-0 z-30">
  <div class="max-w-7xl mx-auto px-5 h-14 flex items-center gap-6">
    <a href="<?= e(url('admin')) ?>" class="flex items-center gap-2 font-semibold text-white">
      <span class="w-6 h-6 rounded-md bg-gradient-to-br from-indigo-400 to-violet-600 grid place-items-center">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.6"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/></svg>
      </span>LinkShield
    </a>
    <nav class="flex items-center gap-1 text-sm">
      <?php foreach (['admin' => 'Links', 'admin/logs' => 'Logs'] as $p => $label):
        $on = rtrim($cur, '/') === rtrim(url($p), '/'); ?>
        <a href="<?= e(url($p)) ?>" class="px-3 py-1.5 rounded-md <?= $on ? 'text-white bg-white/[.06]' : 'text-zinc-400 hover:text-white' ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="ml-auto flex items-center gap-2">
      <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>New link</a>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?>
        <button class="btn btn-ghost" title="Log out">Log out</button></form>
    </div>
  </div>
</header>

<main class="relative max-w-7xl mx-auto px-5 py-8">
  <?php foreach ($flashes as $f): ?>
    <div class="mb-5 rounded-lg border px-4 py-3 text-sm <?= $f['type'] === 'success' ? 'border-emerald-900/60 bg-emerald-950/40 text-emerald-300' : 'border-red-900/60 bg-red-950/40 text-red-300' ?>">
      <?= e($f['msg']) ?>
    </div>
  <?php endforeach; ?>
  <?= $content ?>
</main>

<div id="toast" class="fixed bottom-6 left-1/2 -translate-x-1/2 translate-y-4 opacity-0 transition-all duration-200 z-50 px-4 py-2 rounded-lg bg-white text-zinc-900 text-sm font-medium shadow-2xl pointer-events-none">Copied</div>
<script>
function toast(msg){const t=document.getElementById('toast');t.textContent=msg;t.classList.remove('opacity-0','translate-y-4');clearTimeout(window.__t);window.__t=setTimeout(()=>t.classList.add('opacity-0','translate-y-4'),1400);}
async function copyText(txt){
  try{await navigator.clipboard.writeText(txt);}
  catch(e){const a=document.createElement('textarea');a.value=txt;document.body.appendChild(a);a.select();document.execCommand('copy');a.remove();}
  toast('Copied: '+(txt.length>48?txt.slice(0,48)+'…':txt));
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-copy]');if(b){e.preventDefault();copyText(b.dataset.copy);}});
document.addEventListener('submit',e=>{const m=e.target.dataset.confirm;if(m&&!confirm(m))e.preventDefault();});
</script>
</body>
</html>
