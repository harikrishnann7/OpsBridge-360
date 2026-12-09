<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/helpers/auth.php';

$user = require_login();

$where = '';
$params = [];

if ($user['role'] === 'customer') {
    $where = ' WHERE created_by = ?';
    $params = [$user['id']];
}

$stmt = db()->prepare(
    'SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status NOT IN
            ("resolved","closed")), 0) AS active,
        COALESCE(SUM(status IN
            ("resolved","closed")), 0) AS resolved,
        COALESCE(SUM(priority = "P1" AND status NOT IN
            ("resolved","closed")), 0) AS critical
     FROM incidents' . $where
);

$stmt->execute($params);
$stats = $stmt->fetch();

$servers = 0;

if ($user['role'] !== 'customer') {
    $servers = db()->query(
        'SELECT COUNT(*) FROM servers'
    )->fetchColumn();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>OpsBridge 360 | Dashboard</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">

    <h2>OpsBridge 360</h2>

    <p>IT Operations Platform</p>

    <a href="/dashboard.php">Dashboard</a>

    <a href="/incidents/">Incident Management</a>

    <?php if ($user['role'] !== 'customer'): ?>
        <a href="/servers/">Server Inventory</a>
        <a href="/changes/">Change Management</a>
        <a href="/maintenance/">Maintenance Scheduling</a>
        <a href="/status.php">Infrastructure Status</a>

        <?php if ($user['role'] === 'admin'): ?>
            <a href="/users/">User Management</a>
            <a href="/audit/">Audit Logs</a>
        <?php endif; ?>
    <?php endif; ?>

    <form action="/logout.php" method="POST">
        <input type="hidden"
               name="csrf_token"
               value="<?= e(csrf_token()) ?>">
        <button type="submit">Logout</button>
    </form>

</aside>

<main class="main">

    <header class="topbar">

        <div>
            <h1>Operations Dashboard</h1>
            <p>Welcome, <?= e($user['name']) ?></p>
        </div>

        <span class="role">
            <?= e(strtoupper($user['role'])) ?>
        </span>

    </header>

    <div class="cards">

        <?php if ($user['role'] !== 'customer'): ?>
        <div class="stat-card">
            <p>Total Servers</p>
            <h2><?= e($servers) ?></h2>
        </div>
        <?php endif; ?>

        <div class="stat-card">
            <p>Total Incidents</p>
            <h2><?= e($stats['total']) ?></h2>
        </div>

        <div class="stat-card">
            <p>Active Incidents</p>
            <h2><?= e($stats['active']) ?></h2>
        </div>

        <div class="stat-card">
            <p>Resolved Incidents</p>
            <h2><?= e($stats['resolved']) ?></h2>
        </div>

        <div class="stat-card critical">
            <p>Critical P1 Incidents</p>
            <h2><?= e($stats['critical']) ?></h2>
        </div>

    </div>

    <?php if ($user['role'] !== 'customer'): ?>

    <section class="panel">

        <h2>Infrastructure Status</h2>

        <table>
            <tr>
                <td>Application</td>
                <td class="healthy">Running</td>
            </tr>
            <tr>
                <td>Database</td>
                <td class="healthy">Connected</td>
            </tr>
            <tr>
                <td>Server Hostname</td>
                <td><?= e(gethostname()) ?></td>
            </tr>
            <tr>
                <td>PHP Version</td>
                <td><?= e(PHP_VERSION) ?></td>
            </tr>
            <tr>
                <td>Operating System</td>
                <td><?= e(PHP_OS_FAMILY) ?></td>
            </tr>
            <tr>
                <td>Application Version</td>
                <td>1.0.0</td>
            </tr>
            <tr>
                <td>Server Time (UTC)</td>
                <td><?= e(gmdate('Y-m-d H:i:s')) ?></td>
            </tr>
        </table>

    </section>

    <?php endif; ?>

</main>

</body>
</html>
