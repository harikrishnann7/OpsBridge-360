<?php

return [
    'host' => 'YOUR_RDS_ENDPOINT',
    'port' => 3306,
    'database' => 'opsbridge_db',
    'username' => 'opsbridge_app',
    'password' => 'REPLACE_AT_DEPLOYMENT',
    'ssl_ca' => '/etc/opsbridge/global-bundle.pem'
];
