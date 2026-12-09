<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_role(['admin', 'engineer']);
$pdo = db();
$isAdmin = $user['role'] === 'admin';
$error = '';

$types = ['standard', 'normal', 'emergency'];
$risks = ['low', 'medium', 'high'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    try {

        $pdo->beginTransaction();

        if ($action === 'create') {

            $title = trim((string) ($_POST['title'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $type = (string) ($_POST['change_type'] ?? '');
            $risk = (string) ($_POST['risk_level'] ?? '');
            $implementation = trim((string) ($_POST['implementation_plan'] ?? ''));
            $rollback = trim((string) ($_POST['rollback_plan'] ?? ''));

            if (
                $title === '' ||
                strlen($title) > 200 ||
                $description === '' ||
                $implementation === '' ||
                $rollback === '' ||
                !in_array($type, $types, true) ||
                !in_array($risk, $risks, true)
            ) {
                throw new DomainException(
                    'Please provide all required change details.'
                );
            }

            $stmt = $pdo->prepare(
                "INSERT INTO change_requests
                (title, description, change_type,
                 risk_level, requested_by,
                 implementation_plan, rollback_plan,
                 status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'requested')"
            );

            $stmt->execute([
                $title,
                $description,
                $type,
                $risk,
                $user['id'],
                $implementation,
                $rollback
            ]);

            $id = (int) $pdo->lastInsertId();

            audit_log(
                (int) $user['id'],
                'CREATE',
                'Changes',
                $id
            );

        } elseif ($action === 'update') {

            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $status = (string) ($_POST['status'] ?? '');

            if (!$id || $id < 1) {
                throw new DomainException('Invalid change ID.');
            }

            $stmt = $pdo->prepare(
                'SELECT * FROM change_requests
                 WHERE id = ? FOR UPDATE'
            );

            $stmt->execute([$id]);
            $change = $stmt->fetch();

            if (!$change) {
                throw new DomainException('Change not found.');
            }

            $transitions = [
                'requested' => ['approved', 'rejected'],
                'approved' => ['scheduled'],
                'scheduled' => ['in_progress'],
                'in_progress' => ['completed', 'failed'],
                'rejected' => [],
                'completed' => [],
                'failed' => []
            ];

            $allowed = $transitions[$change['status']];

            if (!$isAdmin) {

                if (
                    (int) $change['requested_by']
                    !== (int) $user['id']
                ) {
                    throw new DomainException('Access denied.');
                }

                $allowed = array_intersect(
                    $allowed,
                    ['in_progress', 'completed', 'failed']
                );
            }

            if (!in_array($status, $allowed, true)) {
                throw new DomainException(
                    'Invalid change status transition.'
                );
            }

            if ($status === 'scheduled') {

                $start = (string) ($_POST['scheduled_start'] ?? '');
                $end = (string) ($_POST['scheduled_end'] ?? '');

                $startDate = DateTimeImmutable::createFromFormat(
                    '!Y-m-d\TH:i', $start
                );

                $endDate = DateTimeImmutable::createFromFormat(
                    '!Y-m-d\TH:i', $end
                );

                if (
                    !$startDate ||
                    !$endDate ||
                    $startDate->format('Y-m-d\TH:i') !== $start ||
                    $endDate->format('Y-m-d\TH:i') !== $end ||
                    $endDate <= $startDate ||
                    $startDate->getTimestamp() < time()
                ) {
                    throw new DomainException(
                        'Select a valid future maintenance window.'
                    );
                }

                $stmt = $pdo->prepare(
                    "UPDATE change_requests
                     SET status = 'scheduled',
                         scheduled_start = ?,
                         scheduled_end = ?
                     WHERE id = ?"
                );

                $stmt->execute([
                    $startDate->format('Y-m-d H:i:s'),
                    $endDate->format('Y-m-d H:i:s'),
                    $id
                ]);

            } elseif ($status === 'approved') {

                $stmt = $pdo->prepare(
                    "UPDATE change_requests
                     SET status = 'approved',
                         approved_by = ?
                     WHERE id = ?"
                );

                $stmt->execute([$user['id'], $id]);

            } else {

                if ($status === 'in_progress') {

                    $now = time();

                    if (
                        empty($change['scheduled_start']) ||
                        empty($change['scheduled_end']) ||
                        $now < strtotime($change['scheduled_start']) ||
                        $now >= strtotime($change['scheduled_end'])
                    ) {
                        throw new DomainException(
                            'Change must start within its scheduled window.'
                        );
                    }
                }

                $stmt = $pdo->prepare(
                    'UPDATE change_requests
                     SET status = ?
                     WHERE id = ?'
                );

                $stmt->execute([$status, $id]);
            }

            audit_log(
                (int) $user['id'],
                strtoupper($status),
                'Changes',
                $id
            );

        } else {
            throw new DomainException('Invalid action.');
        }

        $pdo->commit();

        header('Location: /changes/');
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

$changes = $pdo->query(
    'SELECT c.*, u.name AS requester,
            a.name AS approver
     FROM change_requests c
     JOIN users u ON c.requested_by = u.id
     LEFT JOIN users a ON c.approved_by = a.id
     ORDER BY c.id DESC'
)->fetchAll();

$counts = [
    'requested' => 0,
    'approved' => 0,
    'scheduled' => 0,
    'in_progress' => 0,
    'completed' => 0,
    'failed' => 0,
    'rejected' => 0
];

foreach ($changes as $change) {
    $counts[$change['status']]++;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Change Management</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">

<h2>OpsBridge 360</h2>

<a href="/dashboard.php">Dashboard</a>
<a href="/incidents/">Incident Management</a>
<a href="/servers/">Server Inventory</a>
<a href="/changes/">Change Management</a>

<form method="POST" action="/logout.php">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<button>Logout</button>
</form>

</aside>

<main class="main">

<header class="topbar">
<h1>Change Management</h1>
<span class="role">
<?= e(strtoupper($user['role'])) ?>
</span>
</header>

<div class="cards">

<div class="stat-card">
<p>Total Changes</p>
<h2><?= count($changes) ?></h2>
</div>

<div class="stat-card">
<p>Awaiting Approval</p>
<h2><?= $counts['requested'] ?></h2>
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
<p>Failed</p>
<h2><?= $counts['failed'] ?></h2>
</div>

</div>

<section class="panel">

<h2>Create Change Request</h2>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="create">

<label>Change Title</label>
<input name="title" maxlength="200"
       placeholder="Ubuntu Security Patching"
       required>

<label>Description</label>
<textarea name="description" rows="3" required></textarea>

<div class="form-grid">

<div>
<label>Change Type</label>
<select name="change_type">
<option value="standard">Standard</option>
<option value="normal" selected>Normal</option>
<option value="emergency">Emergency</option>
</select>
</div>

<div>
<label>Risk Level</label>
<select name="risk_level">
<option value="low">Low</option>
<option value="medium" selected>Medium</option>
<option value="high">High</option>
</select>
</div>

</div>

<label>Implementation Plan</label>
<textarea name="implementation_plan"
          rows="4" required></textarea>

<label>Rollback Plan</label>
<textarea name="rollback_plan"
          rows="4" required></textarea>

<br><br>
<button>Create Change Request</button>

</form>

</section>

<section class="panel">

<h2>Change Requests</h2>

<?php foreach ($changes as $change): ?>

<article class="change-card">

<header class="topbar">

<div>
<strong>
CHG<?= str_pad(
    (string) $change['id'], 6, '0', STR_PAD_LEFT
) ?>
</strong>

<h3><?= e($change['title']) ?></h3>
</div>

<span class="change-status <?= e($change['status']) ?>">
<?= e(ucwords(str_replace('_', ' ', $change['status']))) ?>
</span>

</header>

<div class="form-grid">

<div>
<strong>Requested By:</strong>
<?= e($change['requester']) ?>
</div>

<div>
<strong>Approved By:</strong>
<?= e($change['approver'] ?? 'Not approved') ?>
</div>

<div>
<strong>Type:</strong>
<?= e(ucfirst($change['change_type'])) ?>
</div>

<div>
<strong>Risk:</strong>
<?= e(ucfirst($change['risk_level'])) ?>
</div>

<div>
<strong>Scheduled Start:</strong>
<?= e($change['scheduled_start'] ?? 'Not scheduled') ?>
</div>

<div>
<strong>Scheduled End:</strong>
<?= e($change['scheduled_end'] ?? 'Not scheduled') ?>
</div>

</div>

<details>
<summary>View Change Details</summary>

<h4>Description</h4>
<p><?= nl2br(e($change['description'])) ?></p>

<h4>Implementation Plan</h4>
<p><?= nl2br(e($change['implementation_plan'])) ?></p>

<h4>Rollback Plan</h4>
<p><?= nl2br(e($change['rollback_plan'])) ?></p>

</details>

<?php

$allowed = match ($change['status']) {
    'requested' => ['approved', 'rejected'],
    'approved' => ['scheduled'],
    'scheduled' => ['in_progress'],
    'in_progress' => ['completed', 'failed'],
    default => []
};

if (!$isAdmin) {

    if (
        (int) $change['requested_by']
        !== (int) $user['id']
    ) {
        $allowed = [];
    } else {
        $allowed = array_intersect(
            $allowed,
            ['in_progress', 'completed', 'failed']
        );
    }
}

?>

<?php if ($allowed): ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="update">

<input type="hidden" name="id"
       value="<?= (int) $change['id'] ?>">

<label>Update Status</label>

<select name="status">

<?php foreach ($allowed as $status): ?>
<option value="<?= e($status) ?>">
<?= e(ucwords(str_replace('_', ' ', $status))) ?>
</option>
<?php endforeach; ?>

</select>

<?php if ($change['status'] === 'approved'): ?>

<div class="form-grid">

<div>
<label>Scheduled Start (UTC)</label>
<input type="datetime-local"
       name="scheduled_start" required>
</div>

<div>
<label>Scheduled End (UTC)</label>
<input type="datetime-local"
       name="scheduled_end" required>
</div>

</div>

<?php endif; ?>

<br><br>
<button>Update Change</button>

</form>

<?php endif; ?>

</article>

<?php endforeach; ?>

<?php if (!$changes): ?>
<p>No change requests available.</p>
<?php endif; ?>

</section>

</main>
</body>
</html>
