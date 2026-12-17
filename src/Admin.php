<?php
declare(strict_types=1);

final class Admin
{
    /* ---------- Auth ---------- */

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

    /* ---------- Dashboard ---------- */

    public static function dashboard(): void
    {
        require_login();
        $pdo = db();
        $today = date('Y-m-d 00:00:00');

        $stats = [
            'total'  => (int) $pdo->query('SELECT COUNT(*) FROM clicks')->fetchColumn(),
            'today'  => (int) self::scalar('SELECT COUNT(*) FROM clicks WHERE created_at >= ?', [$today]),
            'active' => (int) $pdo->query('SELECT COUNT(*) FROM links WHERE active = 1')->fetchColumn(),
            'links'  => (int) $pdo->query('SELECT COUNT(*) FROM links')->fetchColumn(),
        ];

        $top = self::rows(
            'SELECT slug, COUNT(*) AS c FROM clicks WHERE created_at >= ? GROUP BY slug ORDER BY c DESC LIMIT 5',
            [date('Y-m-d 00:00:00', strtotime('-29 days'))]
        );

        // 14-day series
        $since = date('Y-m-d', strtotime('-13 days'));
        $raw = self::rows("SELECT substr(created_at,1,10) AS d, COUNT(*) AS c FROM clicks WHERE created_at >= ? GROUP BY d", [$since . ' 00:00:00']);
        $map = array_column($raw, 'c', 'd');
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $series[] = ['d' => $d, 'c' => (int) ($map[$d] ?? 0)];
        }

        $devices = self::rows('SELECT device, COUNT(*) AS c FROM clicks WHERE created_at >= ? GROUP BY device ORDER BY c DESC', [date('Y-m-d 00:00:00', strtotime('-29 days'))]);

        $links = $pdo->query('SELECT * FROM links ORDER BY created_at DESC, id DESC')->fetchAll();

        view('dashboard', compact('stats', 'top', 'series', 'devices', 'links') + ['title' => 'Dashboard']);
    }

    /* ---------- Links CRUD ---------- */

    public static function linkForm(): void
    {
        require_login();
        $link = self::blankLink();
        if (isset($_GET['id'])) {
            $st = db()->prepare('SELECT * FROM links WHERE id = ?');
            $st->execute([(int) $_GET['id']]);
            $link = $st->fetch();
            if (!$link) {
                flash('error', 'Link not found.');
                redirect_to('admin');
            }
        }
        view('link_form', ['link' => $link, 'errors' => [], 'title' => $link['id'] ? 'Edit link' : 'New link']);
    }

    public static function linkSave(): void
    {
        require_login();
        require_csrf();
        $id = (int) ($_POST['id'] ?? 0);

        $in = [
            'slug'          => trim((string) ($_POST['slug'] ?? '')),
            'target_url'    => trim((string) ($_POST['target_url'] ?? '')),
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
            $errors['slug'] = 'Use 1–64 chars: letters, numbers, - and _. Must start with a letter/number.';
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
            $errors['mode'] = 'Invalid mode.';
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
            view('link_form', ['link' => $in, 'errors' => $errors, 'title' => $id ? 'Edit link' : 'New link']);
            return;
        }

        $in['append_params'] = ltrim($in['append_params'], '?&');
        $in['strip_params']  = implode(', ', csv_list($in['strip_params']));

        if ($id) {
            $sql = 'UPDATE links SET slug=:slug, target_url=:target_url, mode=:mode, double_hop=:double_hop, passthrough=:passthrough,
                    append_params=:append_params, strip_params=:strip_params, campaign=:campaign, tags=:tags, notes=:notes,
                    active=:active, updated_at=:u WHERE id=:id';
            db()->prepare($sql)->execute($in + ['u' => now(), 'id' => $id]);
            flash('success', 'Link /go/' . $in['slug'] . ' updated.');
        } else {
            $sql = 'INSERT INTO links (slug, target_url, mode, double_hop, passthrough, append_params, strip_params, campaign, tags, notes, active, created_at, updated_at)
                    VALUES (:slug, :target_url, :mode, :double_hop, :passthrough, :append_params, :strip_params, :campaign, :tags, :notes, :active, :c, :u)';
            db()->prepare($sql)->execute($in + ['c' => now(), 'u' => now()]);
            flash('success', 'Link /go/' . $in['slug'] . ' created.');
        }
        redirect_to('admin');
    }

    public static function linkDelete(): void
    {
        require_login();
        require_csrf();
        db()->prepare('DELETE FROM links WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
        flash('success', 'Link deleted (and its click logs).');
        redirect_to('admin');
    }

    public static function linkToggle(): void
    {
        require_login();
        require_csrf();
        db()->prepare('UPDATE links SET active = 1 - active, updated_at = ? WHERE id = ?')->execute([now(), (int) ($_POST['id'] ?? 0)]);
        redirect_to('admin');
    }

    /** AJAX: preview final destination URL from current form values + sample incoming query. */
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

    /* ---------- Logs ---------- */

    public static function logs(): void
    {
        require_login();
        [$where, $args, $slug] = self::logFilter();
        $rows = self::rows("SELECT * FROM clicks $where ORDER BY id DESC LIMIT 500", $args);
        $slugs = db()->query('SELECT slug FROM links ORDER BY slug')->fetchAll(PDO::FETCH_COLUMN);
        view('logs', ['rows' => $rows, 'slug' => $slug, 'slugs' => $slugs, 'title' => 'Click logs']);
    }

    public static function logsCsv(): void
    {
        require_login();
        [$where, $args] = self::logFilter();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="clicks-' . date('Ymd-His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['time', 'slug', 'ip_anon', 'country', 'device', 'mode', 'ref_host']);
        $st = db()->prepare("SELECT created_at, slug, ip_anon, country, device, mode, ref_host FROM clicks $where ORDER BY id DESC");
        $st->execute($args);
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            // Neutralize spreadsheet formula injection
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

    /* ---------- utils ---------- */

    private static function blankLink(): array
    {
        return [
            'id' => 0, 'slug' => '', 'target_url' => '', 'mode' => 'header302', 'double_hop' => 0,
            'passthrough' => 1, 'append_params' => '', 'strip_params' => '', 'campaign' => '',
            'tags' => '', 'notes' => '', 'active' => 1,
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
