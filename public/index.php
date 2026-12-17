<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/Admin.php';

// Resolve route relative to install folder (works in sub-directories too)
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$base = base_path();
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}
$path   = '/' . trim(rawurldecode($path), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Built-in PHP server: let it serve real static files
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

/* ---------- Public redirect routes ---------- */
if (preg_match('#^/go/([A-Za-z0-9_-]{1,64})$#', $path, $m)) {
    Redirector::handleGo($m[1]);
}
if ($path === '/hop') {
    Redirector::handleHop();
}

/* ---------- Admin routes ---------- */
security_headers_admin();

$routes = [
    'GET /'                    => fn() => redirect_to('admin'),
    'GET /login'               => [Admin::class, 'loginForm'],
    'POST /login'              => [Admin::class, 'loginPost'],
    'POST /logout'             => [Admin::class, 'logoutPost'],
    'GET /admin'               => [Admin::class, 'dashboard'],
    'GET /admin/links/new'     => [Admin::class, 'linkForm'],
    'GET /admin/links/edit'    => [Admin::class, 'linkForm'],
    'POST /admin/links/save'   => [Admin::class, 'linkSave'],
    'POST /admin/links/delete' => [Admin::class, 'linkDelete'],
    'POST /admin/links/toggle' => [Admin::class, 'linkToggle'],
    'GET /admin/logs'          => [Admin::class, 'logs'],
    'GET /admin/logs/export'      => [Admin::class, 'logsCsv'],
    'POST /admin/preview'      => [Admin::class, 'preview'],
];

$key = $method . ' ' . $path;
if (isset($routes[$key])) {
    call_user_func($routes[$key]);
    exit;
}

http_response_code(404);
echo 'Not found';
