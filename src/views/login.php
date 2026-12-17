<!doctype html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Sign in · LinkShield</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<style>
  body{background:#09090b;font-family:Inter,system-ui,sans-serif}
  .inp{width:100%;background:#0c0c0f;border:1px solid #26262d;border-radius:9px;padding:.65rem .8rem;color:#fafafa;font-size:.875rem;outline:none}
  .inp:focus{border-color:#6366f1;box-shadow:0 0 0 3px rgba(99,102,241,.18)}
  .grid-bg{background-image:radial-gradient(circle at 1px 1px,#1a1a1f 1px,transparent 0);background-size:22px 22px}
</style>
</head>
<body class="min-h-screen grid place-items-center text-zinc-200 antialiased">
<div class="fixed inset-0 grid-bg opacity-60"></div>
<div class="fixed top-1/4 left-1/2 -translate-x-1/2 w-[600px] h-[300px] bg-indigo-600/15 blur-3xl rounded-full"></div>

<form method="post" action="<?= e(url('login')) ?>" class="relative w-full max-w-sm mx-4 rounded-2xl border border-white/[.07] bg-[#0f0f12]/90 backdrop-blur p-8 shadow-2xl">
  <?= csrf_field() ?>
  <div class="flex items-center gap-2.5 mb-7">
    <span class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-400 to-violet-600 grid place-items-center">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.6"><path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/></svg>
    </span>
    <div>
      <div class="font-semibold text-white leading-tight">LinkShield</div>
      <div class="text-xs text-zinc-500">Redirect &amp; referrer privacy manager</div>
    </div>
  </div>

  <?php if ($error): ?>
    <div class="mb-4 rounded-lg border border-red-900/60 bg-red-950/40 text-red-300 text-sm px-3 py-2.5"><?= e($error) ?></div>
  <?php endif; ?>

  <label class="block text-xs font-medium text-zinc-400 mb-1.5">Username</label>
  <input name="username" class="inp mb-4" autocomplete="username" required autofocus>
  <label class="block text-xs font-medium text-zinc-400 mb-1.5">Password</label>
  <input name="password" type="password" class="inp mb-6" autocomplete="current-password" required>
  <button class="w-full rounded-lg bg-white text-zinc-900 font-medium text-sm py-2.5 hover:bg-zinc-300 transition">Sign in</button>
</form>
</body>
</html>
