<?php
declare(strict_types=1);

function is_logged_in(): bool
{
    start_session();
    return !empty($_SESSION['uid'])
        && ($_SESSION['ua'] ?? '') === hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')
        && (int) ($_SESSION['auth_ver'] ?? -1) === (int) setting('auth_version', 0);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect_to('login');
    }
}

function current_admin_user(): string
{
    return (string) setting('admin_user', 'admin');
}

function login_locked(string $ip): bool
{
    $window = (int) cfg('login_window_sec', 900);
    db()->prepare('DELETE FROM login_attempts WHERE ts < ?')->execute([time() - $window]);
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ?');
    $st->execute([$ip]);
    return (int) $st->fetchColumn() >= (int) cfg('login_max_attempts', 5);
}

function attempt_login(string $user, string $pass): string
{
    $ip = client_ip();
    if (login_locked($ip)) {
        return 'Too many failed attempts. Try again in a few minutes.';
    }
    $hash = (string) setting('admin_password_hash', '');
    if ($hash === '') {
        return 'No admin password set. Run: php bin/hash-password.php "yourpassword" and put it in config.php';
    }
    $userOk = hash_equals(current_admin_user(), $user);
    $passOk = password_verify($pass, $hash);
    if (!$userOk || !$passOk) {
        db()->prepare('INSERT INTO login_attempts (ip, ts) VALUES (?, ?)')->execute([$ip, time()]);
        usleep(400000);
        return 'Invalid username or password.';
    }
    db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid']      = 1;
    $_SESSION['ua']       = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['auth_ver'] = (int) setting('auth_version', 0);
    $_SESSION['csrf']     = bin2hex(random_bytes(32));
    return '';
}

/** Verifies current password and stores new credentials in DB. Returns error or ''. */
function change_credentials(string $current, string $newUser, string $newPass, string $confirm): string
{
    if (!password_verify($current, (string) setting('admin_password_hash', ''))) {
        return 'Current password is incorrect.';
    }
    if (!preg_match('/^[A-Za-z0-9._@-]{3,64}$/', $newUser)) {
        return 'Username: 3–64 chars (letters, numbers, . _ @ -).';
    }
    if ($newPass !== '') {
        if (strlen($newPass) < 10) {
            return 'New password must be at least 10 characters.';
        }
        if ($newPass !== $confirm) {
            return 'New password and confirmation do not match.';
        }
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        set_setting('admin_password_hash', password_hash($newPass, $algo));
    }
    set_setting('admin_user', $newUser);
    // Invalidate every other session, keep this one
    $ver = (int) setting('auth_version', 0) + 1;
    set_setting('auth_version', $ver);
    start_session();
    session_regenerate_id(true);
    $_SESSION['auth_ver'] = $ver;
    return '';
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}
