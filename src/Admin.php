<?php
declare(strict_types=1);

final class Admin
{
    /* ================= Auth ================= */

    public static function loginForm(): void
    {
        if (is_logged_in()) {
            redirect_to('admin');
        }
        view('login', ['error' => ''], false);
    }

    public static function loginPost(): void
    {
        require_csrf();
        $err = attempt_login(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''));
        if ($err === '') {
            redirect_to('admin');
        }
        http_response_code(401);
        view('login', ['error' => $err], false);
    }

    public static function logoutPost(): void
    {
        require_csrf();
        logout();
        redirect_to('login');
    }

    /* ================= Overview ================= */

    public static function overview(): void
    {
        require_login();
        $pdo   = db();
        $today = date('Y-m-d 00:00:00');
        $yday  = date('Y-m-d 00:00:00', strtotime('-1 day'));

        $stats = [
            'total'     => (int) $pdo->query('SELECT COUNT(*) FROM clicks')->fetchColumn(),
            'today'     => (int) self::scalar('SELECT COUNT(*) FROM clicks WHERE created_at >= ?', [$today]),
            'yesterday' => (int) self::scalar('SELECT COUNT(*) FROM clicks WHERE created_at >= ? AND created_at < ?', [$yday, $today]),
            'active'    => (int) $pdo->query('SELECT COUNT(*) FROM links WHERE active = 1')->fetchColumn(),
            'links'     => (int) $pdo->query('SELECT COUNT(*) FROM links')->fetchColumn(),
            'uniq'      => (int) self::scalar('SELECT COUNT(DISTINCT ip_anon) FROM clicks WHERE created_at >= ?', [$today]),
        ];
        $series  = self::dailySeries(30, null);
        $top     = self::rows('SELECT l.id, l.slug, l.target_url, l.active, COUNT(c.id) AS c FROM links l JOIN clicks c ON c.link_id = l.id
                               WHERE c.created_at >= ? GROUP BY l.id ORDER BY c DESC LIMIT 6', [date('Y-m-d 00:00:00', strtotime('-29 days'))]);
        $recent  = $pdo->query('SELECT * FROM clicks ORDER BY id DESC LIMIT 8')->fetchAll();
        $devices = self::rows('SELECT device AS k, COUNT(*) AS c FROM clicks WHERE created_at >= ? GROUP BY device ORDER BY c DESC', [date('Y-m-d 00:00:00', strtotime('-29 days'))]);

        view('overview', compact('stats', 'series', 'top', 'recent', 'devices') + ['title' => 'Overview', 'nav' => 'overview']);
    }

    /* ================= Links ================= */

    public static function links(): void
    {
        require_login();
        $status = (string) ($_GET['status'] ?? 'all');
        $where  = match ($status) {
            'active' => 'WHERE l.active = 1',
            'paused' => 'WHERE l.active = 0',
            default  => '',
        };
        $links = db()->query("SELECT l.*, b.name AS bridge_name,
                (SELECT COUNT(*) FROM clicks c WHERE c.link_id = l.id AND c.created_at >= '" . date('Y-m-d 00:00:00', strtotime('-6 days')) . "') AS c7
                FROM links l LEFT JOIN bridges b ON b.id = l.bridge_id $where ORDER BY l.created_at DESC, l.id DESC")->fetchAll();
        $counts = db()->query('SELECT COUNT(*) AS a, SUM(active) AS act FROM links')->fetch();
        view('links', ['links' => $links, 'status' => $status, 'counts' => $counts, 'title' => 'Links', 'nav' => 'links']);
    }

    public static function linkForm(): void
    {
        require_login();
        $link = self::blankLink();
        $id   = (int) ($_GET['id'] ?? $_GET['dup'] ?? 0);
        if ($id) {
            $st = db()->prepare('SELECT * FROM links WHERE id = ?');
            $st->execute([$id]);
            $found = $st->fetch();
            if (!$found) {
                flash('error', 'Link not found.');
                redirect_to('admin/links');
            }
            $link = $found;
            if (isset($_GET['dup'])) {
                $link['id']   = 0;
                $link['slug'] = '';
            }
        }
        self::renderForm($link, []);
    }

    private static function renderForm(array $link, array $errors): void
    {
        $isEdit = (int) $link['id'] > 0;
        view('link_form', [
            'link'    => $link,
            'errors'  => $errors,
            'bridges' => Bridge::all(),
            'title'   => $isEdit ? 'Edit link' : 'Create link',
            'nav'     => 'links',
        ]);
    }

    public static function linkSave(): void
    {
        require_login();
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);

        $in = [
            'slug'          => trim((string) ($_POST['slug'] ?? '')),
            'target_url'    => trim((string) ($_POST['target_url'] ?? '')),
            'ref_mode'      => ($_POST['ref_mode'] ?? 'none') === 'custom' ? 'custom' : 'none',
            'bridge_id'     => (int) ($_POST['bridge_id'] ?? 0),
            'mode'          => (string) ($_POST['mode'] ?? 'header302'),
            'double_hop'    => isset($_POST['double_hop']) ? 1 : 0,
            'passthrough'   => isset($_POST['passthrough']) ? 1 : 0,
            'append_params' => trim((string) ($_POST['append_params'] ?? '')),
            'strip_params'  => trim((string) ($_POST['strip_params'] ?? '')),
            'campaign'      => mb_substr(trim((string) ($_POST['campaign'] ?? '')), 0, 120),
            'tags'          => implode(', ', array_slice(csv_list((string) ($_POST['tags'] ?? '')), 0, 20)),
            'notes'         => mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 2000),
            'active'        => isset($_POST['active']) ? 1 : 0,
        ];

        $errors = [];
        if ($in['slug'] === '') {
            $in['slug'] = random_slug();
        } elseif (!valid_slug($in['slug'])) {
            $errors['slug'] = 'Use 1–64 chars: letters, numbers, - and _. Must start with a letter or number.';
        } else {
            $st = db()->prepare('SELECT id FROM links WHERE slug = ? AND id != ?');
            $st->execute([$in['slug'], $id]);
            if ($st->fetchColumn()) {
                $errors['slug'] = 'This slug is already taken.';
            }
        }
        $norm = validate_target_url($in['target_url']);
        if ($norm === null) {
            $errors['target_url'] = 'Enter a valid absolute http:// or https:// URL (no credentials, spaces, or loops to this app).';
        } else {
            $in['target_url'] = $norm;
        }
        if (!isset(REDIRECT_MODES[$in['mode']])) {
            $errors['mode'] = 'Invalid redirect method.';
        }
        if ($in['ref_mode'] === 'custom') {
            if ($in['bridge_id'] !== 0 && !Bridge::find($in['bridge_id'])) {
                $errors['bridge_id'] = 'Select a valid referrer bridge.';
            }
        } else {
            $in['bridge_id'] = 0;
        }
        if (strlen($in['append_params']) > 1000 || preg_match('/[\r\n<>"]/', $in['append_params'])) {
            $errors['append_params'] = 'Use a plain query string like utm_source=tg&clickref=abc (max 1000 chars).';
        }
        if (strlen($in['strip_params']) > 1000) {
            $errors['strip_params'] = 'Too long.';
        }

        if ($errors) {
            $in['id'] = $id;
            http_response_code(422);
            self::renderForm($in, $errors);
            return;
        }

        $in['append_params'] = ltrim($in['append_params'], '?&');
        $in['strip_params']  = implode(', ', csv_list($in['strip_params']));

        if ($id) {
            $sql = 'UPDATE links SET slug=:slug, target_url=:target_url, ref_mode=:ref_mode, bridge_id=:bridge_id, mode=:mode,
                    double_hop=:double_hop, passthrough=:passthrough, append_params=:append_params, strip_params=:strip_params,
                    campaign=:campaign, tags=:tags, notes=:notes, active=:active, updated_at=:u WHERE id=:id';
            db()->prepare($sql)->execute($in + ['u' => now(), 'id' => $id]);
            flash('success', 'Link /go/' . $in['slug'] . ' updated.');
        } else {
            $sql = 'INSERT INTO links (slug, target_url, ref_mode, bridge_id, mode, double_hop, passthrough, append_params, strip_params,
                    campaign, tags, notes, active, created_at, updated_at)
                    VALUES (:slug, :target_url, :ref_mode, :bridge_id, :mode, :double_hop, :passthrough, :append_params, :strip_params,
                    :campaign, :tags, :notes, :active, :c, :u)';
            db()->prepare($sql)->execute($in + ['c' => now(), 'u' => now()]);
            flash('success', 'Link /go/' . $in['slug'] . ' created.');
        }
        redirect_to('admin/links');
    }

    public static function linkDelete(): void
    {
        require_login();
        require_csrf();
        db()->prepare('DELETE FROM links WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('success', 'Link deleted along with its click logs.');
        redirect_to('admin/links');
    }

    public static function linkToggle(): void
    {
        require_login();
        require_csrf();
        db()->prepare('UPDATE links SET active = 1 - active, updated_at = ? WHERE id = ?')->execute([now(), (int) ($_POST['id'] ?? 0)]);
        $back = (string) ($_POST['back'] ?? 'admin/links');
        redirect_to(preg_match('#^admin(/[a-z/]*)?(\?[\w=&-]*)?$#', $back) ? $back : 'admin/links');
    }

    /** AJAX: preview final destination URL. */
    public static function preview(): void
    {
        require_login();
        require_csrf();
        header('Content-Type: application/json');
        $url = validate_target_url((string) ($_POST['target_url'] ?? ''));
        if ($url === null) {
            echo json_encode(['ok' => false, 'error' => 'Target URL is not a valid http(s) URL.']);
            return;
        }
        $link = [
            'target_url'    => $url,
            'append_params' => (string) ($_POST['append_params'] ?? ''),
            'strip_params'  => (string) ($_POST['strip_params'] ?? ''),
            'passthrough'   => isset($_POST['passthrough']) ? 1 : 0,
        ];
        $sample = ltrim((string) ($_POST['sample_query'] ?? ''), '?');
        echo json_encode(['ok' => true, 'url' => Redirector::buildDestination($link, $sample)], JSON_UNESCAPED_SLASHES);
    }

    /* ================= Analytics ================= */

    public static function analytics(): void
    {
        require_login();
        $days   = in_array((int) ($_GET['days'] ?? 30), [1, 7, 30, 90], true) ? (int) ($_GET['days'] ?? 30) : 30;
        $linkId = (int) ($_GET['link'] ?? 0);
        $since  = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));

        $w = 'WHERE created_at >= ?';
        $a = [$since];
        if ($linkId) {
            $w .= ' AND link_id = ?';
            $a[] = $linkId;
        }
        $group = fn(string $col, int $limit = 10) => self::rows("SELECT $col AS k, COUNT(*) AS c FROM clicks $w GROUP BY $col ORDER BY c DESC LIMIT $limit", $a);

        $data = [
            'total'     => (int) self::scalar("SELECT COUNT(*) FROM clicks $w", $a),
            'uniq'      => (int) self::scalar("SELECT COUNT(DISTINCT ip_anon) FROM clicks $w", $a),
            'countries' => $group('country'),
            'devices'   => $group('device'),
            'sources'   => $group('ref_host'),
            'modes'     => $group('mode'),
            'links'     => $linkId ? [] : self::rows("SELECT slug AS k, COUNT(*) AS c FROM clicks $w GROUP BY slug ORDER BY c DESC LIMIT 10", $a),
            'hours'     => self::rows("SELECT CAST(substr(created_at,12,2) AS INTEGER) AS k, COUNT(*) AS c FROM clicks $w GROUP BY k", $a),
            'series'    => self::dailySeries($days === 1 ? 7 : $days, $linkId ?: null),
        ];
        $allLinks = db()->query('SELECT id, slug FROM links ORDER BY slug COLLATE NOCASE')->fetchAll();
        view('analytics', $data + ['days' => $days, 'linkId' => $linkId, 'allLinks' => $allLinks, 'title' => 'Analytics', 'nav' => 'analytics']);
    }

    /* ================= Logs ================= */

    public static function logs(): void
    {
        require_login();
        [$where, $args, $slug] = self::logFilter();
        $rows  = self::rows("SELECT * FROM clicks $where ORDER BY id DESC LIMIT 500", $args);
        $slugs = db()->query('SELECT slug FROM links ORDER BY slug COLLATE NOCASE')->fetchAll(PDO::FETCH_COLUMN);
        view('logs', ['rows' => $rows, 'slug' => $slug, 'slugs' => $slugs, 'title' => 'Click logs', 'nav' => 'logs']);
    }

    public static function logsCsv(): void
    {
        require_login();
        [$where, $args] = self::logFilter();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="linkshield-clicks-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['time', 'slug', 'ip_anon', 'country', 'device', 'mode', 'ref_host']);
        $st = db()->prepare("SELECT created_at, slug, ip_anon, country, device, mode, ref_host FROM clicks $where ORDER BY id DESC");
        $st->execute($args);
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            $r = array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $r);
            fputcsv($out, $r);
        }
        fclose($out);
    }

    private static function logFilter(): array
    {
        $slug = trim((string) ($_GET['slug'] ?? ''));
        if ($slug !== '' && valid_slug($slug)) {
            return ['WHERE slug = ?', [$slug], $slug];
        }
        return ['', [], ''];
    }

    /* ================= Referrer bridges ================= */

    public static function bridges(): void
    {
        require_login();
        $bridges = db()->query('SELECT b.*, (SELECT COUNT(*) FROM links l WHERE l.ref_mode = \'custom\' AND l.bridge_id = b.id) AS used
                                FROM bridges b ORDER BY b.name COLLATE NOCASE')->fetchAll();
        $builtinUsed = (int) db()->query("SELECT COUNT(*) FROM links WHERE ref_mode = 'custom' AND bridge_id = 0")->fetchColumn();
        $edit = isset($_GET['edit']) ? Bridge::find((int) $_GET['edit']) : null;
        view('bridges', [
            'bridges' => $bridges, 'builtinUsed' => $builtinUsed, 'edit' => $edit, 'errors' => [],
            'old' => $edit ?? ['id' => 0, 'name' => '', 'bridge_url' => '', 'policy' => 'origin'],
            'title' => 'Referrer bridges', 'nav' => 'bridges',
        ]);
    }

    public static function bridgeSave(): void
    {
        require_login();
        require_csrf();
        $id  = (int) ($_POST['id'] ?? 0);
        $old = [
            'id'         => $id,
            'name'       => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 80),
            'bridge_url' => trim((string) ($_POST['bridge_url'] ?? '')),
            'policy'     => (string) ($_POST['policy'] ?? 'origin'),
        ];
        $errors = [];
        if ($old['name'] === '') {
            $errors['name'] = 'Give the bridge a name, e.g. "My blog".';
        }
        $u = validate_target_url($old['bridge_url']);
        if ($u === null || parse_url($u, PHP_URL_QUERY) !== null || parse_url($u, PHP_URL_FRAGMENT) !== null
            || !preg_match('#\.php$#i', (string) parse_url($u, PHP_URL_PATH))) {
            $errors['bridge_url'] = 'Full URL where you will upload the bridge file, ending in .php — e.g. https://yourblog.com/go.php';
        }
        if (!isset(BRIDGE_POLICIES[$old['policy']])) {
            $errors['policy'] = 'Invalid policy.';
        }
        if ($errors) {
            $bridges = db()->query('SELECT b.*, (SELECT COUNT(*) FROM links l WHERE l.ref_mode = \'custom\' AND l.bridge_id = b.id) AS used FROM bridges b ORDER BY b.name')->fetchAll();
            $builtinUsed = (int) db()->query("SELECT COUNT(*) FROM links WHERE ref_mode = 'custom' AND bridge_id = 0")->fetchColumn();
            http_response_code(422);
            view('bridges', ['bridges' => $bridges, 'builtinUsed' => $builtinUsed, 'edit' => $id ? $old : null, 'errors' => $errors, 'old' => $old,
                'title' => 'Referrer bridges', 'nav' => 'bridges']);
            return;
        }
        if ($id && ($b = Bridge::find($id))) {
            $urlChanged = $b['bridge_url'] !== $u;
            db()->prepare('UPDATE bridges SET name = ?, bridge_url = ?, policy = ?' . ($urlChanged ? ", last_check_ok = 0, last_check_msg = '', last_check_at = ''" : '') . ' WHERE id = ?')
                ->execute([$old['name'], $u, $old['policy'], $id]);
            flash('success', 'Bridge updated. If you changed the policy, download and re-upload the file.');
        } else {
            db()->prepare('INSERT INTO bridges (name, bridge_url, secret, policy, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$old['name'], $u, bin2hex(random_bytes(32)), $old['policy'], now()]);
            flash('success', 'Bridge added. Download the file, upload it to your site, then press Test.');
        }
        redirect_to('admin/bridges');
    }

    public static function bridgeDelete(): void
    {
        require_login();
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);
        // Links using this bridge fall back to "no referrer"
        db()->prepare("UPDATE links SET ref_mode = 'none', bridge_id = 0 WHERE ref_mode = 'custom' AND bridge_id = ?")->execute([$id]);
        db()->prepare('DELETE FROM bridges WHERE id = ?')->execute([$id]);
        flash('success', 'Bridge deleted. Links that used it now redirect with no referrer.');
        redirect_to('admin/bridges');
    }

    public static function bridgeDownload(): void
    {
        require_login();
        $b = Bridge::find((int) ($_GET['id'] ?? 0));
        if (!$b) {
            flash('error', 'Bridge not found.');
            redirect_to('admin/bridges');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . Bridge::fileName($b) . '"');
        echo Bridge::fileContents($b);
    }

    public static function bridgeCheck(): void
    {
        require_login();
        require_csrf();
        $b = Bridge::find((int) ($_POST['id'] ?? 0));
        if ($b) {
            [$ok, $msg] = Bridge::check($b);
            flash($ok ? 'success' : 'error', $b['name'] . ': ' . $msg);
        }
        redirect_to('admin/bridges');
    }

    public static function builtinPolicySave(): void
    {
        require_login();
        require_csrf();
        $p = (string) ($_POST['policy'] ?? 'origin');
        if (isset(BRIDGE_POLICIES[$p])) {
            set_setting('builtin_bridge_policy', $p);
            flash('success', 'Built-in bridge policy saved.');
        }
        redirect_to('admin/bridges');
    }

    /* ================= Settings ================= */

    public static function settings(array $errors = []): void
    {
        require_login();
        $dbFile = (string) cfg('db_path', APP_ROOT . '/storage/linkshield.sqlite');
        $info = [
            'php'     => PHP_VERSION,
            'db_size' => is_file($dbFile) ? filesize($dbFile) : 0,
            'clicks'  => (int) db()->query('SELECT COUNT(*) FROM clicks')->fetchColumn(),
            'version' => APP_VERSION,
            'base'    => base_url(),
        ];
        view('settings', ['errors' => $errors, 'info' => $info, 'title' => 'Settings', 'nav' => 'settings']);
    }

    public static function settingsAccount(): void
    {
        require_login();
        require_csrf();
        $err = change_credentials(
            (string) ($_POST['current_password'] ?? ''),
            trim((string) ($_POST['username'] ?? '')),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['confirm_password'] ?? '')
        );
        if ($err !== '') {
            http_response_code(422);
            self::settings(['account' => $err]);
            return;
        }
        flash('success', 'Account updated. Other sessions have been signed out.');
        redirect_to('admin/settings');
    }

    public static function settingsGeneral(): void
    {
        require_login();
        require_csrf();
        set_setting('global_strip_params', csv_list((string) ($_POST['global_strip_params'] ?? '')));
        set_setting('log_retention_days', max(0, min(3650, (int) ($_POST['log_retention_days'] ?? 90))));
        set_setting('hop_ttl', max(30, min(3600, (int) ($_POST['hop_ttl'] ?? 120))));
        $dm = (string) ($_POST['default_mode'] ?? 'header302');
        set_setting('default_mode', isset(REDIRECT_MODES[$dm]) ? $dm : 'header302');
        flash('success', 'Settings saved.');
        redirect_to('admin/settings');
    }

    public static function settingsClearLogs(): void
    {
        require_login();
        require_csrf();
        db()->exec('DELETE FROM clicks');
        db()->exec('UPDATE links SET clicks = 0');
        db()->exec('VACUUM');
        flash('success', 'All click logs cleared.');
        redirect_to('admin/settings');
    }

    /* ================= utils ================= */

    private static function dailySeries(int $days, ?int $linkId): array
    {
        $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $sql   = 'SELECT substr(created_at,1,10) AS d, COUNT(*) AS c FROM clicks WHERE created_at >= ?' . ($linkId ? ' AND link_id = ?' : '') . ' GROUP BY d';
        $raw   = self::rows($sql, $linkId ? [$since . ' 00:00:00', $linkId] : [$since . ' 00:00:00']);
        $map   = array_column($raw, 'c', 'd');
        $out   = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $out[] = ['d' => $d, 'c' => (int) ($map[$d] ?? 0)];
        }
        return $out;
    }

    private static function blankLink(): array
    {
        return [
            'id' => 0, 'slug' => '', 'target_url' => '', 'ref_mode' => 'none', 'bridge_id' => 0,
            'mode' => (string) setting('default_mode', 'header302'), 'double_hop' => 0, 'passthrough' => 1,
            'append_params' => '', 'strip_params' => '', 'campaign' => '', 'tags' => '', 'notes' => '', 'active' => 1,
        ];
    }

    private static function scalar(string $sql, array $args = [])
    {
        $st = db()->prepare($sql);
        $st->execute($args);
        return $st->fetchColumn();
    }

    private static function rows(string $sql, array $args = []): array
    {
        $st = db()->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }
}
