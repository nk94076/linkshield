<?php
declare(strict_types=1);

const REDIRECT_MODES = [
    'header302' => 'HTTP 302 + no-referrer header',
    'header307' => 'HTTP 307 + no-referrer header',
    'meta'      => 'Meta refresh bridge',
    'js'        => 'JavaScript replace()',
];

function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** Base path where public/index.php lives, e.g. "" or "/links" */
function base_path(): string
{
    static $bp = null;
    if ($bp !== null) {
        return $bp;
    }
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $dir = rtrim($dir === '.' ? '' : $dir, '/');
    // Whole project uploaded into web root + root .htaccess rewriting into /public:
    // hide the "/public" segment from generated URLs.
    $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (str_ends_with($dir, '/public') && !str_starts_with($uri, $dir . '/') && $uri !== $dir) {
        $dir = substr($dir, 0, -7);
    }
    return $bp = $dir;
}

function base_url(): string
{
    $cfg = rtrim((string) cfg('base_url', ''), '/');
    if ($cfg !== '') {
        return $cfg;
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (cfg('trust_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . base_path();
}

function url(string $path = ''): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function short_url(string $slug): string
{
    return base_url() . '/go/' . rawurlencode($slug);
}

function redirect_to(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (cfg('trust_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/* ---------- Visitor info ---------- */

function client_ip(): string
{
    if (cfg('trust_proxy')) {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            return trim($_SERVER['HTTP_CF_CONNECTING_IP']);
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            return trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/** IPv4 -> zero last octet (1.2.3.0). IPv6 -> keep first 48 bits (2001:db8:1::). */
function anonymize_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $p = explode('.', $ip);
        $p[3] = '0';
        return implode('.', $p);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        $bin = substr($bin, 0, 6) . str_repeat("\0", 10);
        return inet_ntop($bin);
    }
    return '';
}

function visitor_country(): string
{
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY'] as $h) {
        $v = strtoupper(trim((string) ($_SERVER[$h] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $v) && $v !== 'XX') {
            return $v;
        }
    }
    return '';
}

function device_type(string $ua): string
{
    if ($ua === '') {
        return 'unknown';
    }
    if (preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|curl|wget|python-requests|headless/i', $ua)) {
        return 'bot';
    }
    if (preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/i', $ua)) {
        return 'tablet';
    }
    if (preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile|windows phone/i', $ua)) {
        return 'mobile';
    }
    return 'desktop';
}

/* ---------- Validation ---------- */

/** Returns normalized URL or null. Only absolute http(s) URLs with a real host are allowed. */
function validate_target_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return null;
    }
    // No whitespace / control chars / backslashes (classic open-redirect tricks)
    if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        return null;
    }
    $p = parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) {
        return null;
    }
    if (!in_array(strtolower($p['scheme']), ['http', 'https'], true)) {
        return null;
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return null; // block https://good.com@evil.com style
    }
    $host = strtolower($p['host']);
    if (!preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)$/i', $host) || str_contains($host, '..')) {
        return null;
    }
    // Prevent redirect loops back into this app's /go/ or /hop
    $selfHost = strtolower(parse_url(base_url(), PHP_URL_HOST) ?? '');
    $path = $p['path'] ?? '';
    if ($host === $selfHost && preg_match('#/(go/|hop)#', $path)) {
        return null;
    }
    return $url;
}

function valid_slug(string $slug): bool
{
    return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/', $slug);
}

function random_slug(int $len = 6): string
{
    $chars = 'abcdefghijkmnpqrstuvwxyz23456789';
    do {
        $s = '';
        for ($i = 0; $i < $len; $i++) {
            $s .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $st = db()->prepare('SELECT 1 FROM links WHERE slug = ?');
        $st->execute([$s]);
    } while ($st->fetchColumn());
    return $s;
}

/** "a, b,c" -> ['a','b','c'] */
function csv_list(string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', $s)), 'strlen'));
}

/* ---------- Session / CSRF / flash ---------- */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('ls_sess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() ?: '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    start_session();
    $t = (string) ($_POST['_csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(419);
        exit('Invalid or expired form token. Go back and refresh the page.');
    }
}

function flash(string $type, string $msg): void
{
    start_session();
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    start_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Views ---------- */

function view(string $name, array $data = [], bool $withLayout = true): void
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_ROOT . '/src/views/' . $name . '.php';
    $content = ob_get_clean();
    if ($withLayout) {
        require APP_ROOT . '/src/views/layout.php';
    } else {
        echo $content;
    }
}

function security_headers_admin(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
}
