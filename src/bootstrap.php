<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '2.0.0');

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config.php missing. Copy config.sample.php to config.php and edit it (see README).');
}
$GLOBALS['CFG'] = require $configFile;

function cfg(string $key, $default = null)
{
    return $GLOBALS['CFG'][$key] ?? $default;
}

date_default_timezone_set((string) cfg('timezone', 'UTC'));

if (cfg('app_secret') === 'CHANGE_ME_TO_A_LONG_RANDOM_STRING' || strlen((string) cfg('app_secret')) < 32) {
    http_response_code(500);
    exit('Set a long random app_secret (32+ chars) in config.php.');
}

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/ui.php';
require __DIR__ . '/Redirector.php';
require __DIR__ . '/Bridge.php';
require __DIR__ . '/Admin.php';
