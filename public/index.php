<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

// Built-in PHP server: serve real static files (assets) directly
$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server' && $rawPath !== '/' && is_file(__DIR__ . $rawPath)) {
    return false;
}

// Resolve route relative to install folder (works in sub-directories too)
$path = $rawPath;
$base = base_path();
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path   = '/' . trim(rawurldecode($path), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ---------- Public redirect routes ---------- */
if (preg_match('#^/go/([A-Za-z0-9_-]{1,64})$#', $path, $m)) {
    Redirector::handleGo($m[1]);
}
if ($path === '/hop') {
    Redirector::handleHop();
}
if ($path === '/b') {
    Redirector::handleBuiltinBridge();
}

/* ---------- Admin routes ---------- */
security_headers_admin();

$routes = [
    'GET /'                        => fn() => redirect_to('admin'),
    'GET /login'                   => [Admin::class, 'loginForm'],
    'POST /login'                  => [Admin::class, 'loginPost'],
    'POST /logout'                 => [Admin::class, 'logoutPost'],
    'GET /admin'                   => [Admin::class, 'overview'],
    'GET /admin/links'             => [Admin::class, 'links'],
    'GET /admin/links/new'         => [Admin::class, 'linkForm'],
    'GET /admin/links/edit'        => [Admin::class, 'linkForm'],
    'POST /admin/links/save'       => [Admin::class, 'linkSave'],
    'POST /admin/links/delete'     => [Admin::class, 'linkDelete'],
    'POST /admin/links/toggle'     => [Admin::class, 'linkToggle'],
    'POST /admin/preview'          => [Admin::class, 'preview'],
    'GET /admin/analytics'         => [Admin::class, 'analytics'],
    'GET /admin/logs'              => [Admin::class, 'logs'],
    'GET /admin/logs/export'       => [Admin::class, 'logsCsv'],
    'GET /admin/bridges'           => [Admin::class, 'bridges'],
    'POST /admin/bridges/save'     => [Admin::class, 'bridgeSave'],
    'POST /admin/bridges/delete'   => [Admin::class, 'bridgeDelete'],
    'POST /admin/bridges/check'    => [Admin::class, 'bridgeCheck'],
    'GET /admin/bridges/download'  => [Admin::class, 'bridgeDownload'],
    'POST /admin/bridges/builtin'  => [Admin::class, 'builtinPolicySave'],
    'GET /admin/settings'          => [Admin::class, 'settings'],
    'POST /admin/settings/account' => [Admin::class, 'settingsAccount'],
    'POST /admin/settings/general' => [Admin::class, 'settingsGeneral'],
    'POST /admin/settings/clear'   => [Admin::class, 'settingsClearLogs'],
];

$key = $method . ' ' . $path;
if (isset($routes[$key])) {
    call_user_func($routes[$key]);
    exit;
}

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><meta charset="utf-8"><title>Not found</title><body style="background:#09090b;color:#a1a1aa;font:15px system-ui;display:grid;place-items:center;height:100vh;margin:0"><div style="text-align:center"><div style="font-size:42px;color:#fafafa;font-weight:600">404</div><p>Page not found.</p></div></body>';
