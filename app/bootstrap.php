<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers/security.php';


date_default_timezone_set('UTC');

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/DatabaseSessionHandler.php';

$pdo = db();

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.gc_maxlifetime', '1800');

session_name('OPSBRIDGE_SESSION');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => getenv('OPSBRIDGE_HTTPS') === '1'
        || (!empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax'
]);

$handler = new DatabaseSessionHandler($pdo);

session_set_save_handler($handler, true);

if (!session_start()) {
    throw new RuntimeException('Session unavailable.');
}
