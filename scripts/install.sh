#!/usr/bin/env bash

set -Eeuo pipefail

if [[ $EUID -ne 0 ]]; then
    echo "Run this script using sudo."
    exit 1
fi

export DEBIAN_FRONTEND=noninteractive

echo "===== UPDATING PACKAGE LIST ====="

apt-get update

echo "===== INSTALLING APPLICATION PACKAGES ====="

apt-get install -y \
    apache2 \
    php \
    libapache2-mod-php \
    php-cli \
    php-mysql \
    php-curl \
    mysql-client \
    git \
    curl \
    unzip \
    ca-certificates

echo "===== CONFIGURING APACHE ====="

a2enmod headers

systemctl enable apache2
systemctl start apache2

echo "===== INSTALLED VERSIONS ====="

apache2 -v
php -v
mysql --version
git --version

echo "===== INSTALLATION COMPLETED ====="
