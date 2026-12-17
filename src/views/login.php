<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Sign in · LinkShield</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>?v=<?= e(APP_VERSION) ?>">
</head>
<body class="bg-ink-950 text-zinc-300 font-sans antialiased min-h-screen grid lg:grid-cols-2">

<section class="hidden lg:flex flex-col justify-between p-12 border-r border-line bg-ink-925 relative overflow-hidden">
  <div class="absolute -top-32 -left-32 w-[520px] h-[520px] rounded-full bg-indigo-600/10 blur-3xl"></div>
  <div class="relative flex items-center gap-2.5">
    <span class="w-9 h-9 rounded-lg bg-gradient-to-br from-indigo-400 to-violet-600 grid place-items-center text-white"><?= icon('shield', 18) ?></span>
    <span class="text-white font-semibold text-lg tracking-tight">LinkShield</span>
  </div>
  <div class="relative max-w-md">
    <h1 class="text-3xl font-semibold text-white tracking-tight leading-tight">Control what every click reveals.</h1>
    <p class="text-zinc-400 mt-4 leading-relaxed">Cloaked redirects, referrer stripping, custom referrer bridges, parameter passthrough and privacy-first analytics — on your own server.</p>
    <ul class="mt-8 space-y-3 text-sm">
      <?php foreach (['No-referrer redirects (302 / 307 / meta / JS)', 'Custom referrer via your own websites', 'Anonymized click analytics'] as $f): ?>
        <li class="flex items-center gap-3 text-zinc-300"><span class="w-5 h-5 rounded-full bg-emerald-500/15 text-emerald-400 grid place-items-center"><?= icon('check', 12) ?></span><?= e($f) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <div class="relative text-xs text-zinc-600">v<?= e(APP_VERSION) ?></div>
</section>

<section class="flex items-center justify-center p-6">
  <form method="post" action="<?= e(url('login')) ?>" class="w-full max-w-sm">
    <?= csrf_field() ?>
    <div class="lg:hidden flex items-center gap-2.5 mb-10">
      <span class="w-9 h-9 rounded-lg bg-gradient-to-br from-indigo-400 to-violet-600 grid place-items-center text-white"><?= icon('shield', 18) ?></span>
      <span class="text-white font-semibold text-lg">LinkShield</span>
    </div>
    <h2 class="text-2xl font-semibold text-white tracking-tight">Sign in</h2>
    <p class="text-sm text-zinc-500 mt-1.5 mb-8">Admin access to your redirect dashboard.</p>

    <?php if ($error): ?>
      <div class="flash flash-err"><span class="text-red-400 shrink-0 mt-px"><?= icon('x', 16) ?></span><?= e($error) ?></div>
    <?php endif; ?>

    <label class="label" for="u">Username</label>
    <input id="u" name="username" class="input mb-5" autocomplete="username" required autofocus>
    <label class="label" for="p">Password</label>
    <input id="p" name="password" type="password" class="input mb-7" autocomplete="current-password" required>
    <button class="btn btn-primary w-full justify-center py-2.5">Sign in</button>
  </form>
</section>
</body>
</html>
