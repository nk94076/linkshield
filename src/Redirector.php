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

        $incoming = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $dest = self::buildDestination($link, $incoming);

        // Re-validate final URL (defense in depth – params can't change scheme/host, but be safe)
        if (validate_target_url($dest) === null) {
            self::notFound();
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            self::logClick($link);
        }

        if ((int) $link['double_hop']) {
            self::send(self::signedHopUrl($dest), $link['mode']);
        }
        self::send($dest, $link['mode']);
    }

    /** Second leg of double-hop: verify signature, then bridge to destination. */
    public static function handleHop(): never
    {
        $d = (string) ($_GET['d'] ?? '');
        $s = (string) ($_GET['s'] ?? '');
        if ($d === '' || $s === '' || !hash_equals(self::sign($d), $s)) {
            self::notFound();
        }
        [$enc, $exp] = array_pad(explode('.', $d, 2), 2, '0');
        if ((int) $exp < time()) {
            self::notFound('This link has expired. Please click the original link again.');
        }
        $url = self::b64urlDecode($enc);
        if ($url === null || validate_target_url($url) === null) {
            self::notFound();
        }
        // Hop page is always a blank meta + JS bridge (works with or without JS)
        self::bridgePage($url, true);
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

        $strip = array_merge((array) cfg('global_strip_params', []), csv_list((string) $link['strip_params']));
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
            $k = explode('=', $pair, 2)[0];
            $key = urldecode($k);
            if ($key === '') {
                continue;
            }
            // Re-encode loosely to avoid raw spaces/quotes slipping through from the admin field
            $out[] = [$key, self::safePair($pair)];
        }
        return $out;
    }

    private static function safePair(string $pair): string
    {
        return preg_replace_callback('/[^A-Za-z0-9\-._~!$\'()*+,;=:@\/?%\[\]]/', fn($m) => rawurlencode($m[0]), $pair);
    }

    /** Later params override earlier ones with the same base key (a[] keys are appended). */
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
            if (str_ends_with($p, '*')) {
                if (str_starts_with($k, rtrim($p, '*'))) {
                    return true;
                }
            } elseif ($k === $p) {
                return true;
            }
        }
        return false;
    }

    /* ================= Responses ================= */

    private static function commonHeaders(): void
    {
        header('Referrer-Policy: no-referrer');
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
                self::bridgePage($url, false);
            case 'js':
                self::bridgePage($url, true);
            case 'header302':
            default:
                self::commonHeaders();
                header('Location: ' . $url, true, 302);
                exit;
        }
    }

    /** Minimal blank bridge page. $js=false -> pure meta refresh; $js=true -> location.replace() + meta fallback. */
    private static function bridgePage(string $url, bool $js): never
    {
        self::commonHeaders();
        $nonce = base64_encode(random_bytes(16));
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=utf-8');

        $attr = e($url);
        $jsUrl = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        echo "<!doctype html><html><head><meta charset=\"utf-8\">";
        echo '<meta name="referrer" content="no-referrer">';
        echo '<meta name="robots" content="noindex,nofollow">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        if ($js) {
            echo "<script nonce=\"$nonce\">window.location.replace($jsUrl);</script>";
            echo "<noscript><meta http-equiv=\"refresh\" content=\"0;url=$attr\"></noscript>";
        } else {
            echo "<meta http-equiv=\"refresh\" content=\"0;url=$attr\">";
        }
        echo '<title>Redirecting…</title></head>';
        echo '<body style="background:#fff;margin:0">';
        echo "<noscript><a href=\"$attr\" rel=\"noreferrer noopener\" style=\"font:14px sans-serif;color:#555;display:block;padding:24px\">Continue</a></noscript>";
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
            . '<body style="background:#0a0a0a;color:#a1a1aa;font:15px system-ui;display:grid;place-items:center;height:100vh;margin:0">'
            . '<div style="text-align:center"><div style="font-size:42px;color:#fafafa;font-weight:600">404</div><p>' . e($msg) . '</p></div></body>';
        exit;
    }

    /* ================= Double-hop signing ================= */

    private static function signedHopUrl(string $dest): string
    {
        $payload = self::b64urlEncode($dest) . '.' . (time() + (int) cfg('hop_ttl', 120));
        return base_url() . '/hop?d=' . $payload . '&s=' . self::sign($payload);
    }

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'hop|' . $payload, (string) cfg('app_secret'));
    }

    private static function b64urlEncode(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $s): ?string
    {
        $r = base64_decode(strtr($s, '-_', '+/'), true);
        return $r === false ? null : $r;
    }

    /* ================= Logging ================= */

    private static function logClick(array $link): void
    {
        try {
            $ua  = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
            $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
            $refHost = $ref !== '' ? (string) (parse_url($ref, PHP_URL_HOST) ?? '') : '';
            $mode = $link['mode'] . ((int) $link['double_hop'] ? '+hop' : '');

            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO clicks (link_id, slug, created_at, ip_anon, country, device, mode, ref_host) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([
                    $link['id'], $link['slug'], now(),
                    anonymize_ip(client_ip()), visitor_country(), device_type($ua), $mode, substr($refHost, 0, 255),
                ]);
            $pdo->prepare('UPDATE links SET clicks = clicks + 1 WHERE id = ?')->execute([$link['id']]);
            $pdo->commit();

            // Occasional pruning of old logs
            $days = (int) cfg('log_retention_days', 90);
            if ($days > 0 && random_int(1, 200) === 1) {
                $pdo->prepare('DELETE FROM clicks WHERE created_at < ?')
                    ->execute([date('Y-m-d H:i:s', strtotime("-$days days"))]);
            }
        } catch (Throwable $t) {
            // Never block a redirect because logging failed
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('LinkShield log error: ' . $t->getMessage());
        }
    }
}
