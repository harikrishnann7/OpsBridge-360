<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/helpers/auth.php';
require_once __DIR__ . '/../app/helpers/metadata.php';

$user = require_role(['admin', 'engineer']);

$metadata = ec2_metadata();

$version = trim(
    file_get_contents(__DIR__ . '/../VERSION') ?: 'Unknown'
);

$details = [
    'Application' => 'OpsBridge 360',
    'Application Version' => $version,
    'Application Status' => 'Running',
    'Database Status' => 'Connected',
    'Hostname' => $metadata['hostname'],
    'EC2 Instance ID' => $metadata['instance_id'],
    'EC2 Instance Type' => $metadata['instance_type'],
    'Private IP Address' => $metadata['private_ip'],
    'Availability Zone' => $metadata['availability_zone'],
    'AWS Region' => $metadata['region'],
    'Operating System' => PHP_OS_FAMILY,
    'PHP Version' => PHP_VERSION,
    'Server Time (UTC)' => gmdate('Y-m-d H:i:s')
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>OpsBridge 360 | Infrastructure Status</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<aside class="sidebar">

<h2>OpsBridge 360</h2>

<a href="/dashboard.php">Dashboard</a>
<a href="/incidents/">Incident Management</a>
<a href="/servers/">Server Inventory</a>
<a href="/changes/">Change Management</a>
<a href="/maintenance/">Maintenance Scheduling</a>
<a href="/status.php">Infrastructure Status</a>

<?php if ($user['role'] === 'admin'): ?>

<a href="/users/">User Management</a>
<a href="/audit/">Audit Logs</a>

<?php endif; ?>

<form method="POST" action="/logout.php">
<input type="hidden" name="csrf_token"
       value="<?= e(csrf_token()) ?>">
<button>Logout</button>
</form>

</aside>

<main class="main">

<header class="topbar">

<h1>Infrastructure Status</h1>

<span class="role">
<?= e(strtoupper($user['role'])) ?>
</span>

</header>

<div class="cards">

<div class="stat-card">
<p>Application</p>
<h2 class="healthy">Running</h2>
</div>

<div class="stat-card">
<p>RDS Database</p>
<h2 class="healthy">Connected</h2>
</div>

<div class="stat-card">
<p>Availability Zone</p>
<h3><?= e($metadata['availability_zone']) ?></h3>
</div>

</div>

<section class="panel">

<h2>Current Application Instance</h2>

<table>

<?php foreach ($details as $label => $value): ?>

<tr>
<td><strong><?= e($label) ?></strong></td>
<td><?= e($value) ?></td>
</tr>

<?php endforeach; ?>

</table>

<br>

<a href="/status.php">Refresh Instance Information</a>

</section>

</main>
</body>
</html>
