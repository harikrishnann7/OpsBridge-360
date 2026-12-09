<?php

declare(strict_types=1);

header('Content-Type: text/plain');
header('Cache-Control: no-store');

ini_set('display_errors', '0');

try {
    require_once __DIR__ . '/../app/config/database.php';

    db()->query('SELECT 1');

    http_response_code(200);
    echo "OK\n";

} catch (Throwable $e) {

    error_log('OpsBridge database health check failed');

    http_response_code(503);
    echo "SERVICE UNAVAILABLE\n";
}
