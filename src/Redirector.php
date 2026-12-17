<?php
declare(strict_types=1);

final class Redirector
{
    /* ================= Public entry points ================= */

    public static function handleGo(string $slug): never
    {
        $st = db()->prepare('SELECT * FROM links WHERE slug = ?');
        $st->execute([$slug]);
        $link = $st->fetch();

        if (!$link || !(int) $link['active']) {
            self::notFound();
        }

        $dest = self::buildDestination($link, (string) ($_SERVER['QUERY_STRING'] ?? ''));
        if (validate_target_url($dest) === null) {
            self::notFound();
        }

        // Custom referrer: send visitor through a bridge so the destination sees the bridge site as referrer
        if (($link['ref_mode'] ?? 'none') === 'custom') {
            $bridgeUrl = self::bridgeUrlFor((int) $link['bridge_id'], $dest);
            if ($bridgeUrl === null) {
                // Bridge deleted/misconfigured: fail safe to plain no-referrer redirect
                self::logClick($link, 'header302');
                self::send($dest, 'header302');
            }
            self::logClick($link, 'custom-ref');
            self::send($bridgeUrl, 'header302'); // first leg strips the original referrer
        }

        self::logClick($link, $link['mode'] . ((int) $link['double_hop'] ? '+hop' : ''));
        if ((int) $link['double_hop']) {
            self::send(self::signedHopUrl($dest), $link['mode']);
        }
        self::send($dest, $link['mode']);
    }

    /** Second leg of double-hop (no referrer). */
    public static function handleHop(): never
    {
        $url = self::verifyPayload((string) ($_GET['d'] ?? ''), (string) ($_GET['s'] ?? ''), self::hopKey(), 'hop|');
        if ($url === null) {
            self::notFound('This link has expired or is invalid. Please click the original link again.');
        }
        self::bridgePage($url, 'no-referrer');
    }

    /** Built-in referrer bridge on this LinkShield domain (destination sees this domain). */
    public static function handleBuiltinBridge(): never
    {
        $url = self::verifyPayload((string) ($_GET['d'] ?? ''), (string) ($_GET['s'] ?? ''), self::builtinKey(), 'bridge|');
        if ($url === null) {
            self::notFound('This link has expired or is invalid. Please click the original link again.');
        }
        $policy = (string) setting('builtin_bridge_policy', 'origin');
        self::bridgePage($url, isset(BRIDGE_POLICIES[$policy]) ? $policy : 'origin');
    }

    /* ================= Bridges ================= */

    /** bridge_id 0 = built-in bridge on this domain. */
    public static function bridgeUrlFor(int $bridgeId, string $dest): ?string
    {
        $payload = b64url_encode($dest) . '.' . (time() + (int) setting('hop_ttl', 120));
        if ($bridgeId === 0) {
            return base_url() . '/b?d=' . $payload . '&s=' . hash_hmac('sha256', 'bridge|' . $payload, self::builtinKey());
        }
        $st = db()->prepare('SELECT * FROM bridges WHERE id = ?');
        $st->execute([$bridgeId]);
        $b = $st->fetch();
        if (!$b) {
            return null;
        }
        $sig = hash_hmac('sha256', 'bridge|' . $payload, $b['secret']);
        $sep = str_contains($b['bridge_url'], '?') ? '&' : '?';
        return $b['bridge_url'] . $sep . 'd=' . $payload . '&s=' . $sig;
    }

    private static function hopKey(): string
    {
        return (string) cfg('app_secret');
    }

    private static function builtinKey(): string
    {
        return hash('sha256', 'builtin-bridge|' . cfg('app_secret'));
    }

    private static function verifyPayload(string $d, string $s, string $key, string $prefix): ?string
    {
        if ($d === '' || $s === '' || !hash_equals(hash_hmac('sha256', $prefix . $d, $key), $s)) {
            return null;
        }
        [$enc, $exp] = array_pad(explode('.', $d, 2), 2, '0');
        if ((int) $exp < time()) {
            return null;
        }
        $url = b64url_decode($enc);
        return ($url !== null && validate_target_url($url) !== null) ? $url : null;
    }

    /* ================= URL building ================= */

    public static function buildDestination(array $link, string $incomingQuery): string
    {
        $target = $link['target_url'];
        $frag = '';
        if (($h = strpos($target, '#')) !== false) {
            $frag   = substr($target, $h);
            $target = substr($target, 0, $h);
        }
        $q = '';
        if (($p = strpos($target, '?')) !== false) {
            $q      = substr($target, $p + 1);
            $target = substr($target, 0, $p);
        }

        $params = self::parseQuery($q);
        $params = self::mergeParams($params, self::parseQuery((string) $link['append_params']));
        if ((int) $link['passthrough'] && $incomingQuery !== '') {
            $params = self::mergeParams($params, self::parseQuery($incomingQuery));
        }

        $strip = array_merge((array) setting('global_strip_params', []), csv_list((string) $link['strip_params']));
        if ($strip) {
            $params = array_values(array_filter($params, fn($pair) => !self::matchesAny($pair[0], $strip)));
        }

        $qs = implode('&', array_map(fn($pair) => $pair[1], $params));
        return $target . ($qs !== '' ? '?' . $qs : '') . $frag;
    }

    /** Returns list of [decodedKey, rawPair]. Keeps raw encoding untouched (no parse_str mangling). */
    public static function parseQuery(string $q): array
    {
        $q = ltrim(trim($q), '?&');
        if ($q === '') {
            return [];
        }
        $out = [];
        foreach (explode('&', $q) as $pair) {
            if ($pair === '') {
                continue;
            }
            $key = urldecode(explode('=', $pair, 2)[0]);
            if ($key === '') {
                continue;
            }
            $out[] = [$key, self::safePair($pair)];
        }
        return $out;
    }

    private static function safePair(string $pair): string
    {
        return preg_replace_callback('/[^A-Za-z0-9\-._~!$\'()*+,;=:@\/?%\[\]]/', fn($m) => rawurlencode($m[0]), $pair);
    }

    private static function mergeParams(array $base, array $add): array
    {
        $addKeys = [];
        foreach ($add as [$k]) {
            if (!str_ends_with($k, '[]')) {
                $addKeys[$k] = true;
            }
        }
        $base = array_values(array_filter($base, fn($p) => !isset($addKeys[$p[0]])));
        return array_merge($base, $add);
    }

    private static function matchesAny(string $key, array $patterns): bool
    {
        $k = strtolower($key);
        foreach ($patterns as $p) {
            $p = strtolower(trim((string) $p));
            if ($p === '') {
                continue;
            }
            if (str_ends_with($p, '*') ? str_starts_with($k, rtrim($p, '*')) : $k === $p) {
                return true;
            }
        }
        return false;
    }

    /* ================= Responses ================= */

    private static function commonHeaders(string $policy = 'no-referrer'): void
    {
        header('Referrer-Policy: ' . $policy);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
    }

    private static function send(string $url, string $mode): never
    {
        switch ($mode) {
            case 'header307':
                self::commonHeaders();
                header('Location: ' . $url, true, 307);
                exit;
            case 'meta':
                self::bridgePage($url, 'no-referrer', false);
            case 'js':
                self::bridgePage($url, 'no-referrer');
            case 'header302':
            default:
                self::commonHeaders();
                header('Location: ' . $url, true, 302);
                exit;
        }
    }

    /** Minimal blank bridge page with the given referrer policy. */
    private static function bridgePage(string $url, string $policy, bool $js = true): never
    {
        self::commonHeaders($policy);
        $nonce = base64_encode(random_bytes(16));
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');

        $attr  = e($url);
        $jsUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
        $rel   = $policy === 'no-referrer' ? ' rel="noreferrer noopener"' : '';

        echo '<!doctype html><html><head><meta charset="utf-8">';
        echo '<meta name="referrer" content="' . e($policy) . '">';
        echo '<meta name="robots" content="noindex,nofollow">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        if ($js) {
            echo "<script nonce=\"$nonce\">window.location.replace($jsUrl);</script>";
            echo "<noscript><meta http-equiv=\"refresh\" content=\"0;url=$attr\"></noscript>";
        } else {
            echo "<meta http-equiv=\"refresh\" content=\"0;url=$attr\">";
        }
        echo '<title>Redirecting…</title></head><body style="background:#fff;margin:0">';
        echo "<noscript><a href=\"$attr\"$rel style=\"font:14px sans-serif;color:#555;display:block;padding:24px\">Continue</a></noscript>";
        echo '</body></html>';
        exit;
    }

    private static function notFound(string $msg = 'This link is not available.'): never
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not found</title>'
            . '<body style="background:#09090b;color:#a1a1aa;font:15px system-ui;display:grid;place-items:center;height:100vh;margin:0">'
            . '<div style="text-align:center"><div style="font-size:42px;color:#fafafa;font-weight:600">404</div><p>' . e($msg) . '</p></div></body>';
        exit;
    }

    private static function signedHopUrl(string $dest): string
    {
        $payload = b64url_encode($dest) . '.' . (time() + (int) setting('hop_ttl', 120));
        return base_url() . '/hop?d=' . $payload . '&s=' . hash_hmac('sha256', 'hop|' . $payload, self::hopKey());
    }

    /* ================= Logging ================= */

    private static function logClick(array $link, string $mode): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return; // HEAD previews are redirected but not counted
        }
        try {
            $ua  = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $refHost = $ref !== '' ? (string) (parse_url($ref, PHP_URL_HOST) ?? '') : '';

            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO clicks (link_id, slug, created_at, ip_anon, country, device, mode, ref_host) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([
                    $link['id'], $link['slug'], now(),
                    anonymize_ip(client_ip()), visitor_country(), device_type($ua), $mode, substr($refHost, 0, 255),
                ]);
            $pdo->prepare('UPDATE links SET clicks = clicks + 1 WHERE id = ?')->execute([$link['id']]);
            $pdo->commit();

            $days = (int) setting('log_retention_days', 90);
            if ($days > 0 && random_int(1, 200) === 1) {
                $pdo->prepare('DELETE FROM clicks WHERE created_at < ?')
                    ->execute([date('Y-m-d H:i:s', strtotime("-$days days"))]);
            }
        } catch (Throwable $t) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('LinkShield log error: ' . $t->getMessage());
        }
    }
}
