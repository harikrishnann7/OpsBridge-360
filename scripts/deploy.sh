#!/usr/bin/env bash

set -Eeuo pipefail

if [[ $EUID -ne 0 ]]; then
    echo "Run this script using sudo."
    exit 1
fi

REPO_URL="https://github.com/harikrishnann7/OpsBridge-360.git"

APP_DIR="/var/www/opsbridge"

CONFIG_DIR="/etc/opsbridge"

APP_REF="${APP_REF:-main}"

echo "===== DOWNLOADING APPLICATION ====="

if [[ -d "$APP_DIR/.git" ]]; then

    git -C "$APP_DIR" fetch origin

else

    git clone "$REPO_URL" "$APP_DIR"

fi

if [[ "$APP_REF" == "main" ]]; then
    git -C "$APP_DIR" checkout --detach origin/main
else
    git -C "$APP_DIR" checkout --detach "$APP_REF"
fi

echo "===== APPLICATION PERMISSIONS ====="

chown -R root:www-data "$APP_DIR"

find "$APP_DIR" -type d -exec chmod 750 {} \;

find "$APP_DIR" -type f -exec chmod 640 {} \;

echo "===== CONFIGURATION DIRECTORY ====="

install -d -m 750 -o root -g www-data "$CONFIG_DIR"

echo "===== DOWNLOADING RDS SSL CERTIFICATE ====="

curl --fail --silent --show-error --retry 3 \
    https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem \
    -o "$CONFIG_DIR/global-bundle.pem"

chown root:www-data "$CONFIG_DIR/global-bundle.pem"

chmod 640 "$CONFIG_DIR/global-bundle.pem"

echo "===== CONFIGURING APACHE VIRTUAL HOST ====="

cat > /etc/apache2/sites-available/opsbridge.conf <<'APACHE'
<VirtualHost *:80>

    DocumentRoot /var/www/opsbridge/public

    DirectoryIndex index.php

    <Directory /var/www/opsbridge/public>
        Options -Indexes +FollowSymLinks
        AllowOverride None
        Require all granted
    </Directory>

    <FilesMatch "^\.">
        Require all denied
    </FilesMatch>

    ErrorLog ${APACHE_LOG_DIR}/opsbridge-error.log

    CustomLog ${APACHE_LOG_DIR}/opsbridge-access.log combined

</VirtualHost>
APACHE

a2dissite 000-default.conf

a2ensite opsbridge.conf

apache2ctl configtest

systemctl restart apache2

echo "===== DEPLOYED GIT COMMIT ====="

git -C "$APP_DIR" log -1 --oneline

echo "===== DEPLOYMENT COMPLETED ====="

curl --fail http://localhost/live.php

