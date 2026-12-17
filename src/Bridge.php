<?php
declare(strict_types=1);

/**
 * Referrer bridges: small PHP files hosted on YOUR websites.
 * The visitor passes through the bridge page, so the destination sees your website as the referrer.
 * Bridges only accept links signed by this LinkShield install (per-bridge secret), so they can't be abused as open redirects.
 */
final class Bridge
{
    public static function all(): array
    {
        return db()->query('SELECT * FROM bridges ORDER BY name COLLATE NOCASE')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $st = db()->prepare('SELECT * FROM bridges WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function builtinLabel(): string
    {
        return 'This LinkShield domain (' . (parse_url(base_url(), PHP_URL_HOST) ?: 'built-in') . ')';
    }

    /** Health check: asks the bridge to prove it holds the right secret. */
    public static function check(array $b): array
    {
        $t   = (string) time();
        $sig = hash_hmac('sha256', 'ping|' . $t, $b['secret']);
        $sep = str_contains($b['bridge_url'], '?') ? '&' : '?';
        $url = $b['bridge_url'] . $sep . 'ls_ping=' . $t . '&s=' . $sig;

        [$code, $body, $err] = self::httpGet($url);
        $json = json_decode((string) $body, true);
        if ($err !== '') {
            $res = [false, 'Could not reach bridge: ' . $err];
        } elseif ($code === 200 && is_array($json) && ($json['ok'] ?? false) === true) {
            $res = [true, 'Bridge installed and responding (policy: ' . ($json['policy'] ?? '?') . ').'];
        } elseif ($code === 403) {
            $res = [false, 'Bridge found but secret does not match. Re-download and re-upload the file.'];
        } elseif ($code === 200 && str_contains((string) $body, '<?php')) {
            $res = [false, 'Server returned PHP source code — PHP is not executing on that site.'];
        } else {
            $res = [false, 'Unexpected response (HTTP ' . $code . '). Is the file uploaded at exactly this URL?'];
        }
        db()->prepare('UPDATE bridges SET last_check_at = ?, last_check_ok = ?, last_check_msg = ? WHERE id = ?')
            ->execute([now(), $res[0] ? 1 : 0, $res[1], $b['id']]);
        return $res;
    }

    private static function httpGet(string $url): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_USERAGENT      => 'LinkShield-BridgeCheck/2.0',
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ]);
            $body = curl_exec($ch);
            $err  = $body === false ? curl_error($ch) : '';
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            return [$code, (string) $body, $err];
        }
        $ctx  = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'user_agent' => 'LinkShield-BridgeCheck/2.0']]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return [0, '', 'request failed'];
        }
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $code = (int) $m[1];
            }
        }
        return [$code, $body, ''];
    }

    /** Standalone bridge file (PHP 7.4+) with the secret baked in. */
    public static function fileContents(array $b): string
    {
        $policy = isset(BRIDGE_POLICIES[$b['policy']]) ? $b['policy'] : 'origin';
        $tpl = <<<'PHPFILE'
<?php
/**
 * LinkShield referrer bridge — "%%NAME%%"
 * Upload this file to your website at:  %%URL%%
 * Visitors pass through this page, so the destination sees your website as the referrer.
 * Only links signed by your LinkShield install are accepted (no open redirect). Keep the secret private.
 */
$LS_SECRET = '%%SECRET%%';
$LS_POLICY = '%%POLICY%%';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, max-age=0');
$d = isset($_GET['d']) ? (string) $_GET['d'] : '';
$s = isset($_GET['s']) ? (string) $_GET['s'] : '';

// Health check used by the LinkShield dashboard "Test" button
if (isset($_GET['ls_ping'])) {
    $t = (string) $_GET['ls_ping'];
    header('Content-Type: application/json');
    if (ctype_digit($t) && abs(time() - (int) $t) < 300 && hash_equals(hash_hmac('sha256', 'ping|' . $t, $LS_SECRET), $s)) {
        echo json_encode(['ok' => true, 'bridge' => 'linkshield', 'v' => 2, 'policy' => $LS_POLICY]);
    } else {
        http_response_code(403);
        echo json_encode(['ok' => false]);
    }
    exit;
}

function ls_fail()
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('This link has expired or is invalid.');
}

if ($d === '' || $s === '' || !hash_equals(hash_hmac('sha256', 'bridge|' . $d, $LS_SECRET), $s)) {
    ls_fail();
}
$parts = explode('.', $d, 2);
if (count($parts) !== 2 || (int) $parts[1] < time()) {
    ls_fail();
}
$url = base64_decode(strtr($parts[0], '-_', '+/'), true);
if ($url === false || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || !preg_match('~^https?://[^/?#@]+(?:[/?#]|$)~i', $url)) {
    ls_fail();
}

header('Referrer-Policy: ' . $LS_POLICY);
header('Content-Type: text/html; charset=utf-8');
$a = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
$j = json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
?><!doctype html>
<html><head><meta charset="utf-8"><meta name="referrer" content="<?php echo $LS_POLICY; ?>"><meta name="robots" content="noindex,nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>Redirecting…</title>
<script>window.location.replace(<?php echo $j; ?>);</script>
<noscript><meta http-equiv="refresh" content="0;url=<?php echo $a; ?>"></noscript>
</head><body style="background:#fff"><noscript><a href="<?php echo $a; ?>" style="font:14px sans-serif;color:#555;display:block;padding:24px">Continue</a></noscript></body></html>
PHPFILE;
        $name = preg_replace('/[^\w .,()-]/u', '', (string) $b['name']);
        $url  = preg_replace('/[^\x21-\x7e]/', '', (string) $b['bridge_url']);
        return strtr($tpl, [
            '%%NAME%%'   => str_replace('*/', '', $name),
            '%%URL%%'    => str_replace('*/', '', $url),
            '%%SECRET%%' => preg_replace('/[^a-f0-9]/', '', $b['secret']),
            '%%POLICY%%' => $policy,
        ]);
    }

    public static function fileName(array $b): string
    {
        $base = basename((string) parse_url($b['bridge_url'], PHP_URL_PATH));
        return preg_match('/^[A-Za-z0-9._-]+\.php$/', $base) ? $base : 'ls-bridge.php';
    }
}
