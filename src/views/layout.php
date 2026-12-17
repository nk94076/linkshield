<?php
$flashes = take_flash();
$nav = $nav ?? '';
$menu = [
    'Workspace' => [
        'overview'  => ['admin', 'Overview', 'home'],
        'links'     => ['admin/links', 'Links', 'link'],
        'analytics' => ['admin/analytics', 'Analytics', 'chart'],
        'logs'      => ['admin/logs', 'Click logs', 'list'],
    ],
    'Configure' => [
        'bridges'   => ['admin/bridges', 'Referrer bridges', 'bridge'],
        'settings'  => ['admin/settings', 'Settings', 'settings'],
    ],
];
$user = current_admin_user();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title ?? 'LinkShield') ?> · LinkShield</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>?v=<?= e(APP_VERSION) ?>">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><rect width='24' height='24' rx='6' fill='%236366f1'/><path d='M12 4 6 6.3v4.5c0 3.8 2.6 7 6 8.2 3.4-1.2 6-4.4 6-8.2V6.3z' fill='white'/></svg>">
</head>
<body class="bg-ink-950 text-zinc-300 font-sans antialiased">

<!-- Sidebar -->
<aside id="sidebar" class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full lg:translate-x-0 transition-transform duration-200 bg-ink-925 border-r border-line flex flex-col">
  <div class="h-16 px-5 flex items-center gap-2.5 border-b border-line">
    <span class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-400 to-violet-600 grid place-items-center text-white shadow-lg shadow-indigo-900/40"><?= icon('shield', 16) ?></span>
    <div class="leading-tight">
      <div class="text-[15px] font-semibold text-white tracking-tight">LinkShield</div>
      <div class="text-[11px] text-zinc-500">Redirect &amp; referrer control</div>
    </div>
  </div>

  <nav class="flex-1 overflow-y-auto px-3 py-5 space-y-6">
    <?php foreach ($menu as $section => $items): ?>
      <div>
        <div class="px-3 mb-2 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-zinc-600"><?= e($section) ?></div>
        <ul class="space-y-0.5">
          <?php foreach ($items as $key => [$path, $label, $ic]): $on = $nav === $key; ?>
            <li>
              <a href="<?= e(url($path)) ?>" class="nav-item <?= $on ? 'nav-item-active' : '' ?>">
                <span class="<?= $on ? 'text-indigo-400' : 'text-zinc-500' ?>"><?= icon($ic, 17) ?></span><?= e($label) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>

    <div class="mx-1 rounded-xl border border-line bg-gradient-to-b from-indigo-500/[.07] to-transparent p-4">
      <div class="flex items-center gap-2 text-white text-[13px] font-medium"><span class="text-indigo-400"><?= icon('bolt', 15) ?></span>Quick create</div>
      <p class="text-[11.5px] text-zinc-500 mt-1.5 leading-relaxed">Shorten &amp; cloak a link with referrer control in seconds.</p>
      <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary btn-sm w-full justify-center mt-3"><?= icon('plus', 14) ?>New link</a>
    </div>
  </nav>

  <div class="p-3 border-t border-line">
    <div class="flex items-center gap-3 rounded-lg px-2 py-2">
      <span class="w-8 h-8 rounded-full bg-zinc-800 border border-line grid place-items-center text-xs font-semibold text-white uppercase"><?= e(mb_substr($user, 0, 1)) ?></span>
      <div class="min-w-0 flex-1">
        <div class="text-[13px] text-white font-medium truncate"><?= e($user) ?></div>
        <div class="text-[11px] text-zinc-500">Administrator</div>
      </div>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?>
        <button class="icon-btn" title="Log out"><?= icon('logout', 16) ?></button>
      </form>
    </div>
  </div>
</aside>
<div id="scrim" class="fixed inset-0 z-30 bg-black/60 hidden lg:hidden"></div>

<!-- Main -->
<div class="lg:pl-64 min-h-screen flex flex-col">
  <header class="sticky top-0 z-20 h-16 border-b border-line bg-ink-950/80 backdrop-blur-md">
    <div class="h-full px-5 lg:px-8 flex items-center gap-4">
      <button id="menuBtn" class="icon-btn lg:hidden" aria-label="Open menu"><?= icon('menu', 18) ?></button>
      <div class="text-sm text-zinc-500 flex items-center gap-2">
        <span class="hidden sm:inline">LinkShield</span><span class="hidden sm:inline text-zinc-700">/</span>
        <span class="text-zinc-200 font-medium"><?= e($title ?? '') ?></span>
      </div>
      <div class="ml-auto flex items-center gap-2">
        <a href="<?= e(url('admin/links/new')) ?>" class="btn btn-primary btn-sm"><?= icon('plus', 14) ?><span class="hidden sm:inline">New link</span></a>
      </div>
    </div>
  </header>

  <main class="flex-1 px-5 lg:px-8 py-8 w-full max-w-[1280px]">
    <?php foreach ($flashes as $f): $ok = $f['type'] === 'success'; ?>
      <div class="flash <?= $ok ? 'flash-ok' : 'flash-err' ?>">
        <span class="<?= $ok ? 'text-emerald-400' : 'text-red-400' ?> shrink-0 mt-px"><?= icon($ok ? 'check' : 'x', 16) ?></span>
        <span><?= e($f['msg']) ?></span>
      </div>
    <?php endforeach; ?>
    <?= $content ?>
  </main>

  <footer class="px-5 lg:px-8 py-6 text-[11.5px] text-zinc-600 border-t border-line">LinkShield v<?= e(APP_VERSION) ?> · Self-hosted · IPs anonymized before storage</footer>
</div>

<div id="toast" class="toast">Copied</div>
<script>
(function(){
  const sb=document.getElementById('sidebar'),sc=document.getElementById('scrim');
  const open=()=>{sb.classList.remove('-translate-x-full');sc.classList.remove('hidden');};
  const close=()=>{sb.classList.add('-translate-x-full');sc.classList.add('hidden');};
  document.getElementById('menuBtn').addEventListener('click',open);sc.addEventListener('click',close);
})();
function toast(msg){const t=document.getElementById('toast');t.textContent=msg;t.classList.add('toast-show');clearTimeout(window.__t);window.__t=setTimeout(()=>t.classList.remove('toast-show'),1600);}
async function copyText(txt){
  try{await navigator.clipboard.writeText(txt);}catch(e){const a=document.createElement('textarea');a.value=txt;document.body.appendChild(a);a.select();document.execCommand('copy');a.remove();}
  toast('Copied to clipboard');
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-copy]');if(b){e.preventDefault();copyText(b.dataset.copy);}});
document.addEventListener('submit',e=>{const m=e.target.dataset.confirm;if(m&&!confirm(m))e.preventDefault();});
</script>
</body>
</html>
