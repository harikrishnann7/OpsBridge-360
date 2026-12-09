<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../app/config/database.php';

echo "===== OPSBRIDGE ADMIN SETUP =====\n";

$name = trim(readline('Admin name: '));
$email = trim(readline('Admin email: '));

if ($name === '' ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    exit("Invalid name or email.\n");
}

echo "Admin password: ";

system('stty -echo');

try {
    $password = rtrim(fgets(STDIN), "\r\n");
} finally {
    system('stty echo');
    echo PHP_EOL;
}

if (strlen($password) < 12) {
    exit("Password must contain at least 12 characters.\n");
}

$pdo = db();

$stmt = $pdo->prepare(
    'SELECT id FROM users WHERE email = ?'
);

$stmt->execute([$email]);

if ($stmt->fetch()) {
    exit("User already exists.\n");
}

$stmt = $pdo->prepare(
    "INSERT INTO users
     (name, email, password_hash, role, status)
     VALUES (?, ?, ?, 'admin', 'active')"
);

$stmt->execute([
    $name,
    $email,
    password_hash($password, PASSWORD_DEFAULT)
]);

echo "Administrator created successfully.\n";
