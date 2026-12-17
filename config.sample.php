<?php
/**
 * LinkShield configuration.
 * Copy this file to config.php and edit the values.
 * Generate the password hash with:  php bin/hash-password.php "YourStrongPassword"
 */
return [
    // Dashboard login
    'admin_user'          => 'admin',
    'admin_password_hash' => '', // paste output of bin/hash-password.php here

    // Secret used to sign double-hop URLs + CSRF. Use a long random string (64+ chars).
    // Generate: php -r "echo bin2hex(random_bytes(32));"
    'app_secret'          => 'CHANGE_ME_TO_A_LONG_RANDOM_STRING',

    // Public base URL of this install, no trailing slash.
    // Leave empty to auto-detect from the request (works for most setups).
    'base_url'            => '',

    // SQLite database path (keep it OUTSIDE public/)
    'db_path'             => __DIR__ . '/storage/linkshield.sqlite',

    'timezone'            => 'Asia/Kolkata',

    // Set true ONLY if you are behind Cloudflare / a trusted reverse proxy.
    // Then CF-Connecting-IP / X-Forwarded-For are used for the visitor IP.
    'trust_proxy'         => false,

    // Params stripped from EVERY link before forwarding (merged with per-link strip list).
    // Supports prefix wildcard, e.g. 'utm_*'. Leave empty if you don't want global stripping.
    'global_strip_params' => ['fbclid', 'mc_eid', '_hsenc', '_hsmi'],

    // Double-hop signed URL validity (seconds)
    'hop_ttl'             => 120,

    // Login lockout: max failed attempts per IP within window
    'login_max_attempts'  => 5,
    'login_window_sec'    => 900,

    // Log retention in days (0 = keep forever). Old rows are pruned occasionally.
    'log_retention_days'  => 90,
];
