<?php
// Usage: php bin/hash-password.php "YourStrongPassword"
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$pw = $argv[1] ?? '';
if ($pw === '') {
    fwrite(STDERR, "Password: ");
    if (stripos(PHP_OS, 'WIN') !== 0) { system('stty -echo'); }
    $pw = trim((string) fgets(STDIN));
    if (stripos(PHP_OS, 'WIN') !== 0) { system('stty echo'); }
    fwrite(STDERR, "\n");
}
if (strlen($pw) < 8) { fwrite(STDERR, "Use at least 8 characters.\n"); exit(1); }
$algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
echo password_hash($pw, $algo), PHP_EOL;
