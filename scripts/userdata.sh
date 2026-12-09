#!/usr/bin/env bash

set -Eeuo pipefail

exec > >(tee -a /var/log/opsbridge-userdata.log) 2>&1

trap 'echo "Deployment failed at line $LINENO"' ERR

export DEBIAN_FRONTEND=noninteractive

REPO_URL="https://github.com/harikrishnann7/OpsBridge-360.git"

APP_REF="${APP_REF:-main}"

export APP_REF

BOOTSTRAP_DIR="/opt/opsbridge-bootstrap"

echo "===== OPSBRIDGE AUTOMATED PROVISIONING ====="

echo "Started: $(date -u)"

apt-get update

apt-get install -y git ca-certificates

if [[ ! -d "$BOOTSTRAP_DIR/.git" ]]; then

    git clone "$REPO_URL" "$BOOTSTRAP_DIR"

else

    git -C "$BOOTSTRAP_DIR" fetch origin

fi

if [[ "$APP_REF" == "main" ]]; then
    git -C "$BOOTSTRAP_DIR" checkout --detach origin/main
else
    git -C "$BOOTSTRAP_DIR" checkout --detach "$APP_REF"
fi

cd "$BOOTSTRAP_DIR"

bash scripts/install.sh

bash scripts/deploy.sh

bash scripts/monitoring.sh

echo "===== CHECKING DATABASE CONFIGURATION ====="

if [[ ! -f /etc/opsbridge/database.php ]]; then

    echo "Database configuration is pending."
    echo "Provision database credentials before full verification."
    exit 1

fi

bash scripts/verify.sh

echo "===== PROVISIONING COMPLETED ====="

echo "Finished: $(date -u)"

