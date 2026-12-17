<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $path = (string) cfg('db_path', APP_ROOT . '/storage/linkshield.sqlite');
    $dir  = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 3000');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS links (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        slug          TEXT NOT NULL UNIQUE COLLATE NOCASE,
        target_url    TEXT NOT NULL,
        mode          TEXT NOT NULL DEFAULT 'header302',
        double_hop    INTEGER NOT NULL DEFAULT 0,
        passthrough   INTEGER NOT NULL DEFAULT 1,
        append_params TEXT NOT NULL DEFAULT '',
        strip_params  TEXT NOT NULL DEFAULT '',
        campaign      TEXT NOT NULL DEFAULT '',
        tags          TEXT NOT NULL DEFAULT '',
        notes         TEXT NOT NULL DEFAULT '',
        active        INTEGER NOT NULL DEFAULT 1,
        clicks        INTEGER NOT NULL DEFAULT 0,
        created_at    TEXT NOT NULL,
        updated_at    TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS clicks (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        link_id    INTEGER NOT NULL REFERENCES links(id) ON DELETE CASCADE,
        slug       TEXT NOT NULL,
        created_at TEXT NOT NULL,
        ip_anon    TEXT NOT NULL DEFAULT '',
        country    TEXT NOT NULL DEFAULT '',
        device     TEXT NOT NULL DEFAULT '',
        mode       TEXT NOT NULL DEFAULT '',
        ref_host   TEXT NOT NULL DEFAULT ''
    );
    CREATE INDEX IF NOT EXISTS idx_clicks_created ON clicks(created_at);
    CREATE INDEX IF NOT EXISTS idx_clicks_link    ON clicks(link_id, created_at);
    CREATE TABLE IF NOT EXISTS login_attempts (
        ip TEXT NOT NULL,
        ts INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS idx_login_ip ON login_attempts(ip, ts);
    CREATE TABLE IF NOT EXISTS bridges (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        name          TEXT NOT NULL,
        bridge_url    TEXT NOT NULL,
        secret        TEXT NOT NULL,
        policy        TEXT NOT NULL DEFAULT 'origin',
        last_check_at TEXT NOT NULL DEFAULT '',
        last_check_ok INTEGER NOT NULL DEFAULT 0,
        last_check_msg TEXT NOT NULL DEFAULT '',
        created_at    TEXT NOT NULL
    );
    CREATE TABLE IF NOT EXISTS settings (
        key   TEXT PRIMARY KEY,
        value TEXT NOT NULL
    );
    ");

    // Column migrations for installs from v1
    $cols = array_column($pdo->query('PRAGMA table_info(links)')->fetchAll(), 'name');
    if (!in_array('ref_mode', $cols, true)) {
        $pdo->exec("ALTER TABLE links ADD COLUMN ref_mode TEXT NOT NULL DEFAULT 'none'");
    }
    if (!in_array('bridge_id', $cols, true)) {
        $pdo->exec('ALTER TABLE links ADD COLUMN bridge_id INTEGER NOT NULL DEFAULT 0');
    }
}

/* ---------- Settings (DB overrides config.php) ---------- */

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null || $key === '__flush') {
        $cache = [];
        foreach (db()->query('SELECT key, value FROM settings') as $r) {
            $cache[$r['key']] = json_decode($r['value'], true);
        }
        if ($key === '__flush') {
            return null;
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : cfg($key, $default);
}

function set_setting(string $key, $value): void
{
    db()->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value')
        ->execute([$key, json_encode($value)]);
    setting('__flush');
}
