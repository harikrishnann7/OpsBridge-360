<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_login();
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $title = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $priority = (string) ($_POST['priority'] ?? 'P3');
    $category = trim((string) ($_POST['category'] ?? ''));

    if (
        $title === '' ||
        strlen($title) > 200 ||
        $description === '' ||
        strlen($category) > 100 ||
        !in_array($priority, ['P1','P2','P3','P4'], true)
    ) {
        $error = 'Please provide valid incident details.';
    } else {

        $stmt = $pdo->prepare(
            'SELECT response_minutes, resolution_minutes
             FROM sla_policies WHERE priority = ?'
        );

        $stmt->execute([$priority]);
        $sla = $stmt->fetch();

        if (!$sla) {
            exit('SLA policy unavailable.');
        }

        $responseDue = gmdate(
            'Y-m-d H:i:s',
            time() + ((int) $sla['response_minutes'] * 60)
        );

        $resolutionDue = gmdate(
            'Y-m-d H:i:s',
            time() + ((int) $sla['resolution_minutes'] * 60)
        );

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO incidents
                (title, description, priority, category,
                 status, created_by, response_due_at,
                 resolution_due_at)
                VALUES (?, ?, ?, ?, 'open', ?, ?, ?)"
            );

            $stmt->execute([
                $title,
                $description,
                $priority,
                $category,
                $user['id'],
                $responseDue,
                $resolutionDue
            ]);

            $incidentId = (int) $pdo->lastInsertId();

            audit_log(
                (int) $user['id'],
                'CREATE',
                'Incidents',
                $incidentId
            );

            $pdo->commit();

        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        header('Location: /incidents/');
        exit;
    }
}

$sql = "SELECT i.*, u.name AS creator,
        a.name AS engineer
        FROM incidents i
        JOIN users u ON i.created_by = u.id
        LEFT JOIN users a ON i.assigned_to = a.id";

$params = [];

if ($user['role'] === 'customer') {
    $sql .= ' WHERE i.created_by = ?';
    $params[] = $user['id'];
}

$sql .= ' ORDER BY i.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$incidents = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Incidents</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">
    <h2>OpsBridge 360</h2>
    <a href="/dashboard.php">Dashboard</a>
    <a href="/incidents/">Incidents</a>

    <form method="POST" action="/logout.php">
        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">
        <button>Logout</button>
    </form>
</aside>

<main class="main">

<header class="topbar">
    <h1>Incident Management</h1>
    <span class="role">
        <?= e(strtoupper($user['role'])) ?>
    </span>
</header>

<section class="panel">

<h2>Create New Incident</h2>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<label>Incident Title</label>
<input name="title" maxlength="200" required>

<label>Description</label>
<textarea name="description" rows="4" required></textarea>

<label>Priority</label>
<select name="priority">
    <option value="P1">P1 - Critical</option>
    <option value="P2">P2 - High</option>
    <option value="P3" selected>P3 - Medium</option>
    <option value="P4">P4 - Low</option>
</select>

<label>Category</label>
<select name="category">
    <option>Linux</option>
    <option>Windows</option>
    <option>AWS Cloud</option>
    <option>Network</option>
    <option>Database</option>
    <option>Application</option>
    <option>Security</option>
    <option>Other</option>
</select>

<br><br>
<button type="submit">Create Incident</button>

</form>
</section>

<section class="panel">

<h2>Incident Tickets (<?= count($incidents) ?>)</h2>

<div class="table-scroll">
<table>
<thead>
<tr>
    <th>Ticket ID</th>
    <th>Title</th>
    <th>Priority</th>
    <th>Status</th>
    <th>Assigned To</th>
    <th>Resolution SLA</th>
    <th>Action</th>
</tr>
</thead>
<tbody>

<?php foreach ($incidents as $incident): ?>

<?php
$finished = in_array(
    $incident['status'],
    ['resolved','closed'],
    true
);

$breached = !empty($incident['resolution_due_at'])
    && strtotime($incident['resolution_due_at'] . ' UTC')
       < time()
    && !$finished;
?>

<tr>
    <td>INC<?= str_pad(
        (string) $incident['id'], 6, '0', STR_PAD_LEFT
    ) ?></td>

    <td><?= e($incident['title']) ?></td>

    <td>
        <span class="priority <?= e($incident['priority']) ?>">
            <?= e($incident['priority']) ?>
        </span>
    </td>

    <td><?= e(ucwords(
        str_replace('_', ' ', $incident['status'])
    )) ?></td>

    <td><?= e($incident['engineer'] ?? 'Unassigned') ?></td>

    <td>
        <?php if ($finished): ?>
            Completed
        <?php elseif ($breached): ?>
            <span class="danger">Breached</span>
        <?php else: ?>
            <?= e($incident['resolution_due_at']) ?> UTC
        <?php endif; ?>
    </td>

    <td>
        <a href="/incidents/view.php?id=<?= (int) $incident['id'] ?>">
            View
        </a>
    </td>
</tr>

<?php endforeach; ?>

<?php if (!$incidents): ?>
<tr>
    <td colspan="7">No incidents available.</td>
</tr>
<?php endif; ?>

</tbody>
</table>
</div>

</section>
</main>
</body>
</html>
