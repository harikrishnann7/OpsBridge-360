<?php

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configFile = getenv('OPSBRIDGE_CONFIG')
        ?: '/etc/opsbridge/database.php';

    if (!is_readable($configFile)) {
        throw new RuntimeException(
            'Database configuration unavailable.'
        );
    }

    $config = require $configFile;

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5
    ];

    if (empty($config['ssl_ca']) ||
        !is_readable($config['ssl_ca'])) {
        throw new RuntimeException(
            'Database TLS certificate unavailable.'
        );
    }

    $options[PDO::MYSQL_ATTR_SSL_CA] = $config['ssl_ca'];
    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;

    $pdo = new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        $options
    );

    $pdo->exec("SET time_zone = '+00:00'");

    return $pdo;
}
