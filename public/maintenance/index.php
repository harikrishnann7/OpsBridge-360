<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_role(['admin', 'engineer']);
$pdo = db();
$isAdmin = $user['role'] === 'admin';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    try {

        $pdo->beginTransaction();

        if ($action === 'create') {

            $serverId = filter_var(
                $_POST['server_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));

            $start = (string) ($_POST['start_time'] ?? '');
            $end = (string) ($_POST['end_time'] ?? '');

            $startDate = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i', $start
            );

            $endDate = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i', $end
            );

            if (
                !$serverId ||
                $serverId < 1 ||
                $title === '' ||
                strlen($title) > 200 ||
                !$startDate ||
                !$endDate ||
                $startDate->format('Y-m-d\TH:i') !== $start ||
                $endDate->format('Y-m-d\TH:i') !== $end ||
                $endDate <= $startDate ||
                $startDate->getTimestamp() < time()
            ) {
                throw new DomainException(
                    'Please provide a valid future maintenance window.'
                );
            }

            $stmt = $pdo->prepare(
                'SELECT id FROM servers
                 WHERE id = ? FOR UPDATE'
            );

            $stmt->execute([$serverId]);

            if (!$stmt->fetch()) {
                throw new DomainException('Server not found.');
            }

            $startSql = $startDate->format('Y-m-d H:i:s');
            $endSql = $endDate->format('Y-m-d H:i:s');

            $stmt = $pdo->prepare(
                "SELECT id FROM maintenance
                 WHERE server_id = ?
                 AND status IN ('scheduled', 'in_progress')
                 AND start_time < ?
                 AND end_time > ?
                 LIMIT 1"
            );

            $stmt->execute([
                $serverId,
                $endSql,
                $startSql
            ]);

            if ($stmt->fetch()) {
                throw new DomainException(
                    'An overlapping maintenance window already exists.'
                );
            }

            $stmt = $pdo->prepare(
                "INSERT INTO maintenance
                 (server_id, title, description,
                  start_time, end_time, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'scheduled', ?)"
            );

            $stmt->execute([
                $serverId,
                $title,
                $description,
                $startSql,
                $endSql,
                $user['id']
            ]);

            $id = (int) $pdo->lastInsertId();

            audit_log(
                (int) $user['id'],
                'CREATE',
                'Maintenance',
                $id
            );

        } elseif ($action === 'update') {

            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $status = (string) ($_POST['status'] ?? '');

            if (!$id || $id < 1) {
                throw new DomainException('Invalid maintenance ID.');
            }

            $stmt = $pdo->prepare(
                'SELECT server_id FROM maintenance WHERE id = ?'
            );

            $stmt->execute([$id]);
            $serverId = $stmt->fetchColumn();

            if (!$serverId) {
                throw new DomainException('Maintenance not found.');
            }

            $stmt = $pdo->prepare(
                'SELECT id FROM servers WHERE id = ? FOR UPDATE'
            );

            $stmt->execute([$serverId]);

            if (!$stmt->fetch()) {
                throw new DomainException('Server not found.');
            }

            $stmt = $pdo->prepare(
                'SELECT * FROM maintenance
                 WHERE id = ? FOR UPDATE'
            );

            $stmt->execute([$id]);
            $maintenance = $stmt->fetch();

            if (!$maintenance) {
                throw new DomainException('Maintenance not found.');
            }

            if (
                !$isAdmin &&
                (int) $maintenance['created_by'] !== (int) $user['id']
            ) {
                throw new DomainException('Access denied.');
            }

            $allowed = match ($maintenance['status']) {
                'scheduled' => ['in_progress', 'cancelled'],
                'in_progress' => ['completed', 'cancelled'],
                default => []
            };

            if (!in_array($status, $allowed, true)) {
                throw new DomainException('Invalid status transition.');
            }

            if ($status === 'in_progress') {

                $now = time();

                if (
                    $now < strtotime($maintenance['start_time']) ||
                    $now >= strtotime($maintenance['end_time'])
                ) {
                    throw new DomainException(
                        'Start maintenance within the scheduled window.'
                    );
                }

                $stmt = $pdo->prepare(
                    "SELECT id FROM maintenance
                     WHERE server_id = ?
                     AND status = 'in_progress'
                     AND id <> ?
                     LIMIT 1"
                );

                $stmt->execute([$serverId, $id]);

                if ($stmt->fetch()) {
                    throw new DomainException(
                        'Another maintenance operation is already active.'
                    );
                }

                $stmt = $pdo->prepare(
                    "UPDATE servers
                     SET status = 'maintenance'
                     WHERE id = ?"
                );

                $stmt->execute([$serverId]);

            } elseif (
                in_array($status, ['completed', 'cancelled'], true)
                && $maintenance['status'] === 'in_progress'
            ) {

                $stmt = $pdo->prepare(
                    "UPDATE servers
                     SET status = 'unknown'
                     WHERE id = ?
                     AND status = 'maintenance'"
                );

                $stmt->execute([$serverId]);
            }

            $stmt = $pdo->prepare(
                'UPDATE maintenance
                 SET status = ?
                 WHERE id = ?'
            );

            $stmt->execute([$status, $id]);

            audit_log(
                (int) $user['id'],
                strtoupper($status),
                'Maintenance',
                $id
            );

        } else {
            throw new DomainException('Invalid action.');
        }

        $pdo->commit();

        header('Location: /maintenance/');
        exit;

    } catch (DomainException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

$servers = $pdo->query(
    'SELECT id, hostname FROM servers ORDER BY hostname'
)->fetchAll();

$records = $pdo->query(
    'SELECT m.*, s.hostname, u.name AS creator
     FROM maintenance m
     JOIN servers s ON m.server_id = s.id
     JOIN users u ON m.created_by = u.id
     ORDER BY m.start_time DESC'
)->fetchAll();

$counts = [
    'scheduled' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'cancelled' => 0
];

foreach ($records as $record) {
    $counts[$record['status']]++;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Maintenance</title>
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

<form method="POST" action="/logout.php">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<button>Logout</button>
</form>

</aside>

<main class="main">

<header class="topbar">
<h1>Maintenance Scheduling</h1>
<span class="role">
<?= e(strtoupper($user['role'])) ?>
</span>
</header>

<div class="cards">

<div class="stat-card">
<p>Total Maintenance</p>
<h2><?= count($records) ?></h2>
</div>

<div class="stat-card">
<p>Scheduled</p>
<h2><?= $counts['scheduled'] ?></h2>
</div>

<div class="stat-card">
<p>In Progress</p>
<h2><?= $counts['in_progress'] ?></h2>
</div>

<div class="stat-card">
<p>Completed</p>
<h2 class="healthy"><?= $counts['completed'] ?></h2>
</div>

<div class="stat-card critical">
<p>Cancelled</p>
<h2><?= $counts['cancelled'] ?></h2>
</div>

</div>

<section class="panel">

<h2>Schedule New Maintenance</h2>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="create">

<label>Select Server</label>

<select name="server_id" required>

<option value="">Choose Server</option>

<?php foreach ($servers as $server): ?>

<option value="<?= (int) $server['id'] ?>">
<?= e($server['hostname']) ?>
</option>

<?php endforeach; ?>

</select>

<label>Maintenance Title</label>

<input name="title"
       maxlength="200"
       placeholder="Linux Security Patching"
       required>

<label>Description</label>

<textarea name="description" rows="4"
          placeholder="Maintenance activity details"></textarea>

<div class="form-grid">

<div>
<label>Start Time (UTC)</label>
<input type="datetime-local"
       name="start_time" required>
</div>

<div>
<label>End Time (UTC)</label>
<input type="datetime-local"
       name="end_time" required>
</div>

</div>

<br><br>

<button>Schedule Maintenance</button>

</form>
</section>

<section class="panel">

<h2>Maintenance Calendar</h2>

<div class="table-scroll">

<table>

<thead>
<tr>
<th>ID</th>
<th>Server</th>
<th>Maintenance</th>
<th>Start (UTC)</th>
<th>End (UTC)</th>
<th>Duration</th>
<th>Created By</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>

<tbody>

<?php foreach ($records as $record): ?>

<?php

$duration = max(
    0,
    strtotime($record['end_time'])
    - strtotime($record['start_time'])
);

$hours = intdiv($duration, 3600);
$minutes = intdiv($duration % 3600, 60);

$allowed = match ($record['status']) {
    'scheduled' => ['in_progress', 'cancelled'],
    'in_progress' => ['completed', 'cancelled'],
    default => []
};

if (
    !$isAdmin &&
    (int) $record['created_by'] !== (int) $user['id']
) {
    $allowed = [];
}

?>

<tr>

<td>MNT<?= str_pad(
    (string) $record['id'], 6, '0', STR_PAD_LEFT
) ?></td>

<td><?= e($record['hostname']) ?></td>

<td>
<strong><?= e($record['title']) ?></strong>

<details>
<summary>Details</summary>
<p><?= nl2br(e($record['description'])) ?></p>
</details>
</td>

<td><?= e($record['start_time']) ?></td>
<td><?= e($record['end_time']) ?></td>

<td><?= $hours ?>h <?= $minutes ?>m</td>

<td><?= e($record['creator']) ?></td>

<td>
<span class="change-status <?= e($record['status']) ?>">
<?= e(ucwords(str_replace('_', ' ', $record['status']))) ?>
</span>
</td>

<td>

<?php if ($allowed): ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="update">

<input type="hidden" name="id"
       value="<?= (int) $record['id'] ?>">

<select name="status">

<?php foreach ($allowed as $status): ?>

<option value="<?= e($status) ?>">
<?= e(ucwords(str_replace('_', ' ', $status))) ?>
</option>

<?php endforeach; ?>

</select>

<br><br>
<button>Update</button>

</form>

<?php else: ?>

-

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

<?php if (!$records): ?>

<tr>
<td colspan="9">No maintenance scheduled.</td>
</tr>

<?php endif; ?>

</tbody>

</table>

</div>
</section>

</main>
</body>
</html>
