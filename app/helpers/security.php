<?php

declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

header(
    'Permissions-Policy: camera=(), microphone=(), geolocation=()'
);

header(
    "Content-Security-Policy: default-src 'self'; " .
    "script-src 'self'; style-src 'self'; " .
    "img-src 'self' data:; object-src 'none'; " .
    "base-uri 'self'; frame-ancestors 'none'; " .
    "form-action 'self'"
);

header('Cache-Control: no-store');
