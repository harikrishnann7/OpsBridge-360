<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/helpers/auth.php';

if (current_user()) {
    header('Location: /dashboard.php');
} else {
    header('Location: /login.php');
}

exit;
