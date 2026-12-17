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
    ");
}
