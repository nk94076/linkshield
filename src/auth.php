<?php
declare(strict_types=1);

function is_logged_in(): bool
{
    start_session();
    return !empty($_SESSION['uid']) && ($_SESSION['ua'] ?? '') === hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect_to('login');
    }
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
    $hash = (string) cfg('admin_password_hash', '');
    if ($hash === '') {
        return 'No admin_password_hash set in config.php. Run: php bin/hash-password.php "yourpassword"';
    }
    $userOk = hash_equals((string) cfg('admin_user', 'admin'), $user);
    $passOk = password_verify($pass, $hash);
    if (!$userOk || !$passOk) {
        db()->prepare('INSERT INTO login_attempts (ip, ts) VALUES (?, ?)')->execute([$ip, time()]);
        usleep(400000);
        return 'Invalid username or password.';
    }
    db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = 1;
    $_SESSION['ua']  = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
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
