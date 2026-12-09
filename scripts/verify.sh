#!/usr/bin/env bash

set -uo pipefail

FAILED=0

check() {

    local name="$1"

    shift

    if "$@" >/dev/null 2>&1; then
        echo "[PASS] $name"
    else
        echo "[FAIL] $name"
        FAILED=1
    fi
}

echo "======================================"
echo "     OPSBRIDGE DEPLOYMENT CHECK"
echo "======================================"

check "Apache service" \
    systemctl is-active --quiet apache2

check "Apache configuration" \
    apache2ctl configtest

check "PHP installation" \
    php -v

check "PHP MySQL extension" \
    php -r 'exit(extension_loaded("pdo_mysql") ? 0 : 1);'

check "Application source" \
    test -f /var/www/opsbridge/public/index.php

check "Database configuration" \
    test -f /etc/opsbridge/database.php

check "RDS SSL certificate" \
    test -f /etc/opsbridge/global-bundle.pem

check "Apache health endpoint" \
    curl -fsS --max-time 10 http://localhost/health.html

check "PHP health endpoint" \
    curl -fsS --max-time 10 http://localhost/live.php

check "RDS database connectivity" \
    curl -fsS --max-time 10 http://localhost/health.php

check "Node Exporter service" \
    systemctl is-active --quiet prometheus-node-exporter

check "Node Exporter metrics" \
    curl -fsS --max-time 10 http://localhost:9100/metrics

echo "======================================"

if [[ "$FAILED" -eq 0 ]]; then

    echo "ALL CHECKS PASSED"

else

    echo "ONE OR MORE CHECKS FAILED"

fi

exit "$FAILED"

