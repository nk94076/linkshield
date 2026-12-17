<?php
declare(strict_types=1);

const REDIRECT_MODES = [
    'header302' => 'HTTP 302 redirect',
    'header307' => 'HTTP 307 redirect',
    'meta'      => 'Meta refresh bridge',
    'js'        => 'JavaScript redirect',
];

const BRIDGE_POLICIES = [
    'origin'     => 'Domain only (https://yoursite.com/)',
    'unsafe-url' => 'Full bridge page URL',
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
    // Client-sent headers are only trusted behind a proxy (Cloudflare etc.); GEOIP_* comes from the server itself
    $keys = cfg('trust_proxy') ? ['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'GEOIP_COUNTRY_CODE'] : ['GEOIP_COUNTRY_CODE'];
    foreach ($keys as $h) {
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
    if ($host === $selfHost && preg_match('#/(go/|hop|b$)#', $path)) {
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

/* ---------- UI helpers ---------- */

function icon(string $name, int $size = 16): string
{
    $paths = [
        'home'     => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/>',
        'link'     => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'bridge'   => '<path d="M2 18h20M4 18V9M20 18V9M2 9c4 0 6-4 10-4s6 4 10 4M8 18v-6M16 18v-6M12 18v-7"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'copy'     => '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 1 1 3 3L7 19l-4 1 1-4z"/>',
        'trash'    => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'eye-off'  => '<path d="M17.9 17.9A10 10 0 0 1 12 20c-7 0-11-8-11-8a18 18 0 0 1 5.1-5.9M9.9 4.2A9 9 0 0 1 12 4c7 0 11 8 11 8a18 18 0 0 1-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 1 1-4.2-4.2"/>',
        'globe'    => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'check'    => '<path d="M20 6 9 17l-5-5"/>',
        'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
        'external' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>',
        'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'shield'   => '<path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/>',
        'bolt'     => '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>',
        'pause'    => '<path d="M6 4h4v16H6zM14 4h4v16h-4z"/>',
        'duplicate'=> '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M4 16V5a1 1 0 0 1 1-1h11"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function country_flag(string $cc): string
{
    if (!preg_match('/^[A-Z]{2}$/', $cc)) {
        return '🌐';
    }
    return mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65);
}

function time_ago(string $ts): string
{
    $d = time() - strtotime($ts);
    if ($d < 60) return $d . 's ago';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    return floor($d / 86400) . 'd ago';
}

function b64url_encode(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function b64url_decode(string $s): ?string
{
    $r = base64_decode(strtr($s, '-_', '+/'), true);
    return $r === false ? null : $r;
}
