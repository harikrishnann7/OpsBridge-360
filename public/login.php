<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/helpers/auth.php';

if (current_user()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare(
        "SELECT id, name, email, password_hash, role
         FROM users
         WHERE email = ? AND status = 'active'"
    );

    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user &&
        password_verify($password, $user['password_hash'])) {

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Login session failed.');
        }

        $_SESSION = [];
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_version'] = hash(
            'sha256', $user['password_hash']
        );

        audit_log(
            (int) $user['id'],
            'LOGIN',
            'Authentication'
        );

        header('Location: /dashboard.php');
        exit;

    } else {
        $error = 'Invalid email or password.';

        audit_log(
            null,
            'LOGIN_FAILED',
            'Authentication'
        );
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>OpsBridge 360 | Login</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="login-body">

<div class="login-card">

    <div class="brand">OpsBridge 360</div>

    <p class="subtitle">
        IT Infrastructure & Incident Management
    </p>

    <h2>Welcome back</h2>

    <?php if ($error): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">

        <label>Email address</label>

        <input type="email"
               name="email"
               autocomplete="username"
               placeholder="Enter your email"
               required>

        <label>Password</label>

        <input type="password"
               name="password"
               autocomplete="current-password"
               placeholder="Enter your password"
               required>

        <button type="submit">Sign In</button>

    </form>

    <p class="footer">
        OpsBridge 360 | Version 1.0.0
    </p>

</div>

</body>
</html>
