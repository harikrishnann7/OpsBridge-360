<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/helpers/auth.php';

$user = require_role(['admin']);
$pdo = db();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $action = $_POST['action'] ?? '';

    try {

        $pdo->beginTransaction();

        if ($action === 'create') {

            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $role = (string) ($_POST['role'] ?? '');

            if (
                $name === '' ||
                strlen($name) > 100 ||
                strlen($email) > 191 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($password) < 12 ||
                strlen($password) > 72 ||
                !in_array($role, ['engineer', 'customer'], true)
            ) {
                throw new DomainException(
                    'Invalid user details. Password must contain 12 to 72 bytes.'
                );
            }

            $stmt = $pdo->prepare(
                "INSERT INTO users
                 (name, email, password_hash, role, status)
                 VALUES (?, ?, ?, ?, 'active')"
            );

            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $role
            ]);

            $id = (int) $pdo->lastInsertId();

        } else {

            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                throw new DomainException('Invalid user ID.');
            }

            $stmt = $pdo->prepare(
                'SELECT * FROM users
                 WHERE id = ? FOR UPDATE'
            );

            $stmt->execute([$id]);
            $target = $stmt->fetch();

            if (!$target) {
                throw new DomainException('User not found.');
            }

            if ($target['role'] === 'admin') {
                throw new DomainException(
                    'Administrator accounts are protected.'
                );
            }

            if ($action === 'edit') {

                $name = trim((string) ($_POST['name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));

                if (
                    $name === '' ||
                    strlen($name) > 100 ||
                    strlen($email) > 191 ||
                    !filter_var($email, FILTER_VALIDATE_EMAIL)
                ) {
                    throw new DomainException('Invalid user details.');
                }

                $stmt = $pdo->prepare(
                    'UPDATE users SET name = ?, email = ?
                     WHERE id = ?'
                );

                $stmt->execute([$name, $email, $id]);

            } elseif ($action === 'status') {

                $status = (string) ($_POST['status'] ?? '');

                if (!in_array(
                    $status, ['active', 'inactive'], true
                )) {
                    throw new DomainException('Invalid account status.');
                }

                $stmt = $pdo->prepare(
                    'UPDATE users SET status = ? WHERE id = ?'
                );

                $stmt->execute([$status, $id]);

            } elseif ($action === 'password') {

                $password = (string) ($_POST['password'] ?? '');

                if (
                    strlen($password) < 12 ||
                    strlen($password) > 72
                ) {
                    throw new DomainException(
                        'Password must contain 12 to 72 bytes.'
                    );
                }

                $stmt = $pdo->prepare(
                    'UPDATE users SET password_hash = ?
                     WHERE id = ?'
                );

                $stmt->execute([
                    password_hash($password, PASSWORD_DEFAULT),
                    $id
                ]);

            } else {
                throw new DomainException('Invalid action.');
            }
        }

        audit_log(
            (int) $user['id'],
            strtoupper($action),
            'Users',
            (int) $id
        );

        $pdo->commit();

        header('Location: /users/');
        exit;

    } catch (DomainException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e->getCode() === '23000') {
            $error = 'Email already exists or data is invalid.';
        } else {
            throw $e;
        }

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}

$users = $pdo->query(
    'SELECT id, name, email, role, status, created_at
     FROM users ORDER BY id DESC'
)->fetchAll();

$counts = [
    'admin' => 0,
    'engineer' => 0,
    'customer' => 0,
    'active' => 0,
    'inactive' => 0
];

foreach ($users as $account) {
    $counts[$account['role']]++;
    $counts[$account['status']]++;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | User Management</title>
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
<h1>User Management</h1>
<span class="role">ADMIN</span>
</header>

<div class="cards">

<div class="stat-card">
<p>Total Users</p>
<h2><?= count($users) ?></h2>
</div>

<div class="stat-card">
<p>Administrators</p>
<h2><?= $counts['admin'] ?></h2>
</div>

<div class="stat-card">
<p>Engineers</p>
<h2><?= $counts['engineer'] ?></h2>
</div>

<div class="stat-card">
<p>Customers</p>
<h2><?= $counts['customer'] ?></h2>
</div>

<div class="stat-card">
<p>Active Accounts</p>
<h2 class="healthy"><?= $counts['active'] ?></h2>
</div>

<div class="stat-card critical">
<p>Inactive Accounts</p>
<h2><?= $counts['inactive'] ?></h2>
</div>

</div>

<section class="panel">

<h2>Create New User</h2>

<?php if ($error): ?>
<div class="error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">

<input type="hidden" name="action" value="create">

<div class="form-grid">

<div>
<label>Full Name</label>
<input name="name" maxlength="100" required>
</div>

<div>
<label>Email Address</label>
<input type="email" name="email"
       maxlength="191" required>
</div>

<div>
<label>Password</label>
<input type="password" name="password"
       minlength="12" maxlength="72"
       autocomplete="new-password" required>
</div>

<div>
<label>User Role</label>
<select name="role">
<option value="engineer">Engineer</option>
<option value="customer">Customer</option>
</select>
</div>

</div>

<br><br>
<button>Create User</button>

</form>

</section>

<section class="panel">

<h2>Registered Users</h2>

<div class="table-scroll">

<table>
<thead>
<tr>
<th>ID</th>
<th>Name</th>
<th>Email</th>
<th>Role</th>
<th>Status</th>
<th>Created</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php foreach ($users as $account): ?>

<tr>

<td><?= (int) $account['id'] ?></td>
<td><?= e($account['name']) ?></td>
<td><?= e($account['email']) ?></td>
<td><?= e(ucfirst($account['role'])) ?></td>

<td>
<span class="server-status <?= $account['status'] === 'active'
    ? 'online' : 'offline' ?>">
<?= e(ucfirst($account['status'])) ?>
</span>
</td>

<td><?= e($account['created_at']) ?></td>

<td>

<?php if ($account['role'] !== 'admin'): ?>

<details>

<summary>Manage Account</summary>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="edit">
<input type="hidden" name="id"
       value="<?= (int) $account['id'] ?>">

<label>Name</label>
<input name="name" maxlength="100"
       value="<?= e($account['name']) ?>" required>

<label>Email</label>
<input type="email" name="email" maxlength="191"
       value="<?= e($account['email']) ?>" required>

<br><br>
<button>Save Details</button>

</form>

<hr>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="password">
<input type="hidden" name="id"
       value="<?= (int) $account['id'] ?>">

<label>New Password</label>
<input type="password" name="password"
       minlength="12" maxlength="72"
       autocomplete="new-password" required>

<br><br>
<button>Reset Password</button>

</form>

<hr>

<form method="POST">

<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<input type="hidden" name="action" value="status">
<input type="hidden" name="id"
       value="<?= (int) $account['id'] ?>">

<input type="hidden" name="status"
       value="<?= $account['status'] === 'active'
           ? 'inactive' : 'active' ?>">

<button class="<?= $account['status'] === 'active'
    ? 'btn-danger' : 'btn-success' ?>">

<?= $account['status'] === 'active'
    ? 'Deactivate' : 'Activate' ?>

</button>

</form>

</details>

<?php else: ?>

<span class="healthy">Protected Account</span>

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>
</section>

</main>
</body>
</html>
