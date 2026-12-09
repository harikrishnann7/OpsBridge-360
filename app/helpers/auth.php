<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT id, name, email, role, status, password_hash
         FROM users
         WHERE id = ? AND status = 'active'"
    );

    $stmt->execute([$_SESSION['user_id']]);

    $account = $stmt->fetch();

    if (!$account || !hash_equals(
        hash('sha256', $account['password_hash']),
        (string) ($_SESSION['auth_version'] ?? '')
    )) {
        $_SESSION = [];
        return null;
    }

    unset($account['password_hash']);

    return $account;
}

function require_login(): array
{
    $user = current_user();

    if (!$user) {
        header('Location: /login.php');
        exit;
    }

    return $user;
}

function require_role(array $roles): array
{
    $user = require_login();

    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        exit('Access denied.');
    }

    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('Invalid security token.');
    }
}

function audit_log(
    ?int $userId,
    string $action,
    string $module,
    ?int $recordId = null,
    ?string $details = null
): void {
    $stmt = db()->prepare(
        'INSERT INTO audit_logs
        (user_id, action, module, record_id,
         details, ip_address)
        VALUES (?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $userId,
        $action,
        $module,
        $recordId,
        $details,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}
