#!/usr/bin/env bash

set -Eeuo pipefail

if [[ $EUID -ne 0 ]]; then
    echo "Run this script using sudo."
    exit 1
fi

echo "===== INSTALLING NODE EXPORTER ====="

apt-get update

apt-get install -y prometheus-node-exporter

systemctl enable prometheus-node-exporter

systemctl start prometheus-node-exporter

echo "===== NODE EXPORTER STATUS ====="

systemctl is-active prometheus-node-exporter

echo "===== METRICS ENDPOINT ====="

curl --fail --silent \
    http://localhost:9100/metrics \
    -o /dev/null

echo "Node Exporter is running on port 9100."

