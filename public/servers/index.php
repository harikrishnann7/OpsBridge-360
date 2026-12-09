<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_role(['admin', 'engineer']);
$pdo = db();
$error = '';

$environments = ['production', 'development', 'testing'];
$statuses = ['online', 'offline', 'maintenance', 'unknown'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $id = filter_var(
        $_POST['id'] ?? 0,
        FILTER_VALIDATE_INT
    );

    $hostname = trim((string) ($_POST['hostname'] ?? ''));
    $ip = trim((string) ($_POST['ip_address'] ?? ''));
    $os = trim((string) ($_POST['operating_system'] ?? ''));
    $instance = trim((string) ($_POST['instance_id'] ?? ''));
    $az = trim((string) ($_POST['availability_zone'] ?? ''));
    $environment = (string) ($_POST['environment'] ?? '');
    $status = (string) ($_POST['status'] ?? '');
    $description = trim((string) ($_POST['description'] ?? ''));

    if (
        $id === false || $id < 0 ||
        $hostname === '' ||
        strlen($hostname) > 150 ||
        strlen($os) > 100 ||
        strlen($instance) > 50 ||
        strlen($az) > 30 ||
        ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) ||
        !in_array($environment, $environments, true) ||
        !in_array($status, $statuses, true)
    ) {
        $error = 'Please provide valid server details.';
    } else {

        $values = [
            $hostname,
            $ip ?: null,
            $os,
            $instance,
            $az,
            $environment,
            $status,
            $description
        ];

        $pdo->beginTransaction();

        try {

            if ($id > 0) {

                $check = $pdo->prepare(
                    'SELECT id FROM servers
                     WHERE id = ? FOR UPDATE'
                );

                $check->execute([$id]);

                if (!$check->fetch()) {
                    throw new DomainException('Server not found.');
                }

                $stmt = $pdo->prepare(
                    'UPDATE servers SET
                     hostname = ?,
                     ip_address = ?,
                     operating_system = ?,
                     instance_id = ?,
                     availability_zone = ?,
                     environment = ?,
                     status = ?,
                     description = ?
                     WHERE id = ?'
                );

                $values[] = $id;
                $stmt->execute($values);

                $action = 'UPDATE';

            } else {

                $stmt = $pdo->prepare(
                    'INSERT INTO servers
                     (hostname, ip_address, operating_system,
                      instance_id, availability_zone,
                      environment, status, description)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );

                $stmt->execute($values);

                $id = (int) $pdo->lastInsertId();
                $action = 'CREATE';
            }

            audit_log(
                (int) $user['id'],
                $action,
                'Servers',
                $id
            );

            $pdo->commit();

            header('Location: /servers/');
            exit;

        } catch (DomainException $e) {

            $pdo->rollBack();
            $error = $e->getMessage();

        } catch (PDOException $e) {

            $pdo->rollBack();

            if ($e->getCode() === '23000') {
                $error = 'Hostname already exists or data is invalid.';
            } else {
                throw $e;
            }

        } catch (Throwable $e) {

            $pdo->rollBack();
            throw $e;
        }
    }
}

$edit = [];

$editId = filter_input(
    INPUT_GET,
    'edit',
    FILTER_VALIDATE_INT
);

if ($editId && $editId > 0) {

    $stmt = $pdo->prepare(
        'SELECT * FROM servers WHERE id = ?'
    );

    $stmt->execute([$editId]);
    $edit = $stmt->fetch() ?: [];
}

$servers = $pdo->query(
    'SELECT * FROM servers ORDER BY id DESC'
)->fetchAll();

$counts = array_fill_keys($statuses, 0);

foreach ($servers as $server) {
    $counts[$server['status']]++;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Server Inventory</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">

    <h2>OpsBridge 360</h2>

    <a href="/dashboard.php">Dashboard</a>
    <a href="/incidents/">Incident Management</a>
    <a href="/servers/">Server Inventory</a>

    <form method="POST" action="/logout.php">
        <input type="hidden" name="csrf_token"
               value="<?= e(csrf_token()) ?>">
        <button>Logout</button>
    </form>

</aside>

<main class="main">

<header class="topbar">
    <h1>Server Inventory</h1>
    <span class="role">
        <?= e(strtoupper($user['role'])) ?>
    </span>
</header>

<div class="cards">

    <div class="stat-card">
        <p>Total Servers</p>
        <h2><?= count($servers) ?></h2>
    </div>

    <div class="stat-card">
        <p>Online</p>
        <h2 class="healthy"><?= $counts['online'] ?></h2>
    </div>

    <div class="stat-card critical">
        <p>Offline</p>
        <h2><?= $counts['offline'] ?></h2>
    </div>

    <div class="stat-card">
        <p>Maintenance</p>
        <h2><?= $counts['maintenance'] ?></h2>
    </div>

    <div class="stat-card">
        <p>Unknown</p>
        <h2><?= $counts['unknown'] ?></h2>
    </div>

</div>

<section class="panel">

<h2><?= $edit ? 'Edit Server' : 'Register New Server' ?></h2>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="id"
       value="<?= (int) ($edit['id'] ?? 0) ?>">

<div class="form-grid">

<div>
<label>Hostname</label>
<input name="hostname" maxlength="150"
       value="<?= e($edit['hostname'] ?? '') ?>"
       placeholder="HMS-WEB-01" required>
</div>

<div>
<label>IP Address</label>
<input name="ip_address"
       value="<?= e($edit['ip_address'] ?? '') ?>"
       placeholder="10.20.1.25">
</div>

<div>
<label>Operating System</label>
<input name="operating_system" maxlength="100"
       value="<?= e($edit['operating_system'] ?? '') ?>"
       placeholder="Ubuntu 24.04">
</div>

<div>
<label>EC2 Instance ID</label>
<input name="instance_id" maxlength="50"
       value="<?= e($edit['instance_id'] ?? '') ?>"
       placeholder="i-xxxxxxxxxxxxxxxxx">
</div>

<div>
<label>Availability Zone</label>
<input name="availability_zone" maxlength="30"
       value="<?= e($edit['availability_zone'] ?? '') ?>"
       placeholder="ap-south-1a">
</div>

<div>
<label>Environment</label>
<select name="environment">

<?php foreach ($environments as $env): ?>

<option value="<?= e($env) ?>"
    <?= ($edit['environment'] ?? 'production') === $env
        ? 'selected' : '' ?>>
    <?= e(ucfirst($env)) ?>
</option>

<?php endforeach; ?>

</select>
</div>

<div>
<label>Server Status</label>
<select name="status">

<?php foreach ($statuses as $state): ?>

<option value="<?= e($state) ?>"
    <?= ($edit['status'] ?? 'unknown') === $state
        ? 'selected' : '' ?>>
    <?= e(ucfirst($state)) ?>
</option>

<?php endforeach; ?>

</select>
</div>

</div>

<label>Description</label>
<textarea name="description" rows="3"><?= e(
    $edit['description'] ?? ''
) ?></textarea>

<br><br>

<button type="submit">
    <?= $edit ? 'Update Server' : 'Register Server' ?>
</button>

<?php if ($edit): ?>
<a href="/servers/">Cancel</a>
<?php endif; ?>

</form>
</section>

<section class="panel">

<h2>Registered Infrastructure</h2>

<div class="table-scroll">

<table>
<thead>
<tr>
    <th>ID</th>
    <th>Hostname</th>
    <th>IP Address</th>
    <th>Operating System</th>
    <th>Instance ID</th>
    <th>AZ</th>
    <th>Environment</th>
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>

<tbody>

<?php foreach ($servers as $server): ?>

<tr>
    <td>SRV<?= str_pad(
        (string) $server['id'], 4, '0', STR_PAD_LEFT
    ) ?></td>

    <td><?= e($server['hostname']) ?></td>
    <td><?= e($server['ip_address'] ?? '-') ?></td>
    <td><?= e($server['operating_system']) ?></td>
    <td><?= e($server['instance_id']) ?></td>
    <td><?= e($server['availability_zone']) ?></td>
    <td><?= e(ucfirst($server['environment'])) ?></td>

    <td>
        <span class="server-status <?= e($server['status']) ?>">
            <?= e(ucfirst($server['status'])) ?>
        </span>
    </td>

    <td>
        <a href="/servers/?edit=<?= (int) $server['id'] ?>">
            Edit
        </a>
    </td>
</tr>

<?php endforeach; ?>

<?php if (!$servers): ?>
<tr>
    <td colspan="9">No servers registered.</td>
</tr>
<?php endif; ?>

</tbody>
</table>

</div>
</section>

</main>
</body>
</html>
