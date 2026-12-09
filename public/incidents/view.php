<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_login();
$pdo = db();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Invalid incident ID.');
}

$stmt = $pdo->prepare(
    'SELECT * FROM incidents WHERE id = ?'
);

$stmt->execute([$id]);
$incident = $stmt->fetch();

if (!$incident) {
    http_response_code(404);
    exit('Incident not found.');
}

if (
    $user['role'] === 'customer' &&
    (int) $incident['created_by'] !== (int) $user['id']
) {
    http_response_code(403);
    exit('Access denied.');
}

$isAdmin = $user['role'] === 'admin';

$canUpdate = $isAdmin || (
    $user['role'] === 'engineer' &&
    (int) $incident['assigned_to'] === (int) $user['id']
);

$transitions = [
    'open' => ['assigned','in_progress'],
    'assigned' => ['in_progress','pending'],
    'in_progress' => ['pending','resolved'],
    'pending' => ['in_progress','resolved'],
    'resolved' => ['closed'],
    'closed' => []
];

$allowed = $transitions[$incident['status']];

if (!$isAdmin) {
    $allowed = array_values(
        array_diff($allowed, ['assigned','closed'])
    );
}

$engineers = [];

if ($isAdmin) {
    $engineers = $pdo->query(
        "SELECT id, name FROM users
         WHERE role = 'engineer'
         AND status = 'active'
         ORDER BY name"
    )->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    $pdo->beginTransaction();

    try {

        $stmt = $pdo->prepare(
            'SELECT * FROM incidents WHERE id = ? FOR UPDATE'
        );

        $stmt->execute([$id]);
        $incident = $stmt->fetch();

        $canUpdate = $isAdmin || (
            $user['role'] === 'engineer' &&
            (int) $incident['assigned_to'] === (int) $user['id']
        );

        if ($action === 'assign' && $isAdmin) {

            if (in_array(
                $incident['status'],
                ['resolved','closed'], true
            )) {
                throw new DomainException('Incident already completed.');
            }

            $engineerId = filter_var(
                $_POST['engineer_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $stmt = $pdo->prepare(
                "SELECT id FROM users
                 WHERE id = ? AND role = 'engineer'
                 AND status = 'active'"
            );

            $stmt->execute([$engineerId]);

            if (!$stmt->fetch()) {
                throw new DomainException('Invalid engineer.');
            }

            $stmt = $pdo->prepare(
                "UPDATE incidents
                 SET assigned_to = ?,
                 status = CASE WHEN status = 'open'
                     THEN 'assigned' ELSE status END
                 WHERE id = ?"
            );

            $stmt->execute([$engineerId, $id]);

        } elseif ($action === 'update' && $canUpdate) {

            $status = (string) ($_POST['status'] ?? '');
            $notes = trim((string) ($_POST['notes'] ?? ''));

            $valid = $transitions[$incident['status']];

            if (!$isAdmin) {
                $valid = array_diff($valid, ['assigned','closed']);
            }

            if (!in_array($status, $valid, true)) {
                throw new DomainException('Invalid status transition.');
            }

            if ($status === 'resolved' && $notes === '') {
                throw new DomainException('Resolution notes required.');
            }

            if (
                $status === 'assigned' &&
                empty($incident['assigned_to'])
            ) {
                throw new DomainException('Assign an engineer first.');
            }

            $stmt = $pdo->prepare(
                "UPDATE incidents
                 SET status = ?,
                 responded_at = CASE
                     WHEN ? = 'in_progress'
                     THEN COALESCE(responded_at, UTC_TIMESTAMP())
                     ELSE responded_at END,
                 resolved_at = CASE
                     WHEN ? = 'resolved'
                     THEN UTC_TIMESTAMP()
                     ELSE resolved_at END,
                 resolution_notes = CASE
                     WHEN ? = 'resolved'
                     THEN ? ELSE resolution_notes END
                 WHERE id = ?"
            );

            $stmt->execute([
                $status, $status, $status,
                $status, $notes, $id
            ]);

        } elseif ($action === 'comment') {

            $comment = trim((string) ($_POST['comment'] ?? ''));

            if ($comment === '') {
                throw new DomainException('Comment cannot be empty.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO incident_comments
                 (incident_id, user_id, comment)
                 VALUES (?, ?, ?)'
            );

            $stmt->execute([
                $id, $user['id'], $comment
            ]);

        } else {
            throw new DomainException('Action not permitted.');
        }

        audit_log(
            (int) $user['id'],
            strtoupper($action),
            'Incidents',
            $id
        );

        $pdo->commit();

    } catch (DomainException $e) {

        $pdo->rollBack();
        http_response_code(400);
        exit(e($e->getMessage()));

    } catch (Throwable $e) {

        $pdo->rollBack();
        throw $e;
    }

    header('Location: /incidents/view.php?id=' . $id);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT c.*, u.name
     FROM incident_comments c
     JOIN users u ON c.user_id = u.id
     WHERE c.incident_id = ?
     ORDER BY c.id DESC'
);

$stmt->execute([$id]);
$comments = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>Incident Details | OpsBridge 360</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">
    <h2>OpsBridge 360</h2>
    <a href="/dashboard.php">Dashboard</a>
    <a href="/incidents/">Incidents</a>
</aside>

<main class="main">

<h1>INC<?= str_pad(
    (string) $id, 6, '0', STR_PAD_LEFT
) ?></h1>

<section class="panel">

<h2><?= e($incident['title']) ?></h2>

<table>
<tr>
    <td>Description</td>
    <td><?= nl2br(e($incident['description'])) ?></td>
</tr>
<tr>
    <td>Priority</td>
    <td><?= e($incident['priority']) ?></td>
</tr>
<tr>
    <td>Status</td>
    <td><?= e($incident['status']) ?></td>
</tr>
<tr>
    <td>Category</td>
    <td><?= e($incident['category']) ?></td>
</tr>
<tr>
    <td>Created</td>
    <td><?= e($incident['created_at']) ?> UTC</td>
</tr>
<tr>
    <td>Response Deadline</td>
    <td><?= e($incident['response_due_at']) ?> UTC</td>
</tr>
<tr>
    <td>Resolution Deadline</td>
    <td><?= e($incident['resolution_due_at']) ?> UTC</td>
</tr>
<tr>
    <td>Resolution Notes</td>
    <td><?= nl2br(e($incident['resolution_notes'] ?? '')) ?></td>
</tr>
</table>

</section>

<?php if ($isAdmin && !in_array(
    $incident['status'], ['resolved','closed'], true
)): ?>

<section class="panel">
<h2>Assign Engineer</h2>

<form method="POST">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="assign">

<select name="engineer_id" required>
<option value="">Select Engineer</option>

<?php foreach ($engineers as $engineer): ?>
<option value="<?= (int) $engineer['id'] ?>">
    <?= e($engineer['name']) ?>
</option>
<?php endforeach; ?>

</select>
<br><br>
<button>Assign Ticket</button>
</form>
</section>

<?php endif; ?>

<?php if ($canUpdate && $allowed): ?>

<section class="panel">
<h2>Update Incident</h2>

<form method="POST">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="update">

<label>New Status</label>
<select name="status" required>

<?php foreach ($allowed as $status): ?>
<option value="<?= e($status) ?>">
    <?= e(ucwords(str_replace('_',' ',$status))) ?>
</option>
<?php endforeach; ?>

</select>

<label>Resolution Notes</label>
<textarea name="notes" rows="4"></textarea>

<br><br>
<button>Update Incident</button>
</form>
</section>

<?php endif; ?>

<section class="panel">

<h2>Incident Comments</h2>

<form method="POST">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="comment">

<textarea name="comment" rows="3" required></textarea>

<br><br>
<button>Add Comment</button>
</form>

<?php foreach ($comments as $comment): ?>

<hr>
<strong><?= e($comment['name']) ?></strong>
<small><?= e($comment['created_at']) ?> UTC</small>
<p><?= nl2br(e($comment['comment'])) ?></p>

<?php endforeach; ?>

</section>

</main>
</body>
</html>
