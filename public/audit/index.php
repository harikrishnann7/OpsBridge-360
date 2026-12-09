<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_role(['admin']);
$pdo = db();

$modules = [
    'Authentication',
    'Incidents',
    'Servers',
    'Changes',
    'Maintenance',
    'Users'
];

$module = (string) ($_GET['module'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));

$sql = 'SELECT a.*, u.name, u.email
        FROM audit_logs a
        LEFT JOIN users u ON a.user_id = u.id
        WHERE 1 = 1';

$params = [];

if (in_array($module, $modules, true)) {
    $sql .= ' AND a.module = ?';
    $params[] = $module;
}

if ($search !== '') {

    $sql .= ' AND (
        u.name LIKE ? OR
        u.email LIKE ? OR
        a.action LIKE ? OR
        a.ip_address LIKE ?
    )';

    $term = '%' . $search . '%';

    array_push(
        $params,
        $term,
        $term,
        $term,
        $term
    );
}

$sql .= ' ORDER BY a.id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$logs = $stmt->fetchAll();

$total = $pdo->query(
    'SELECT COUNT(*) FROM audit_logs'
)->fetchColumn();

$today = $pdo->query(
    'SELECT COUNT(*) FROM audit_logs
     WHERE created_at >= UTC_DATE()'
)->fetchColumn();

$failed = $pdo->query(
    "SELECT COUNT(*) FROM audit_logs
     WHERE action = 'LOGIN_FAILED'
     AND created_at >= UTC_DATE()"
)->fetchColumn();

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Audit Logs</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">

<h2>OpsBridge 360</h2>

<a href="/dashboard.php">Dashboard</a>
<a href="/incidents/">Incident Management</a>
<a href="/servers/">Server Inventory</a>
<a href="/changes/">Change Management</a>
<a href="/maintenance/">Maintenance</a>
<a href="/users/">User Management</a>
<a href="/audit/">Audit Logs</a>

<form method="POST" action="/logout.php">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<button>Logout</button>
</form>

</aside>

<main class="main">

<header class="topbar">
<h1>Security and Audit Logs</h1>
<span class="role">ADMIN</span>
</header>

<div class="cards">

<div class="stat-card">
<p>Total Audit Events</p>
<h2><?= e($total) ?></h2>
</div>

<div class="stat-card">
<p>Today's Events (UTC)</p>
<h2><?= e($today) ?></h2>
</div>

<div class="stat-card critical">
<p>Today's Failed Logins</p>
<h2><?= e($failed) ?></h2>
</div>

</div>

<section class="panel">

<h2>Filter Audit Logs</h2>

<form method="GET">

<div class="form-grid">

<div>
<label>Application Module</label>

<select name="module">

<option value="">All Modules</option>

<?php foreach ($modules as $item): ?>

<option value="<?= e($item) ?>"
    <?= $module === $item ? 'selected' : '' ?>>

<?= e($item) ?>

</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Search</label>
<input name="search"
       value="<?= e($search) ?>"
       placeholder="Name, email, action or IP">
</div>

</div>

<br><br>

<button>Apply Filter</button>
<a href="/audit/">Clear Filters</a>

</form>

</section>

<section class="panel">

<h2>Activity History</h2>

<p>Showing up to 200 matching audit events.</p>

<div class="table-scroll">

<table>

<thead>
<tr>
<th>Event ID</th>
<th>Timestamp (UTC)</th>
<th>User</th>
<th>Action</th>
<th>Module</th>
<th>Record ID</th>
<th>Source IP</th>
<th>Details</th>
</tr>
</thead>

<tbody>

<?php foreach ($logs as $log): ?>

<tr>

<td><?= e($log['id']) ?></td>
<td><?= e($log['created_at']) ?></td>

<td>
<?= e($log['name'] ?? 'Unauthenticated/System') ?>
</td>

<td>

<span class="<?= $log['action'] === 'LOGIN_FAILED'
    ? 'danger' : '' ?>">

<?= e($log['action']) ?>

</span>

</td>

<td><?= e($log['module']) ?></td>
<td><?= e($log['record_id'] ?? '-') ?></td>
<td><?= e($log['ip_address'] ?? '-') ?></td>
<td><?= e($log['details'] ?? '-') ?></td>

</tr>

<?php endforeach; ?>

<?php if (!$logs): ?>

<tr>
<td colspan="8">No audit events found.</td>
</tr>

<?php endif; ?>

</tbody>

</table>

</div>
</section>

</main>
</body>
</html>
