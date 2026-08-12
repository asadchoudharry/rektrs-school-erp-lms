#!/usr/bin/env bash
set -Eeuo pipefail

domain="${STAGING_DOMAIN:-staging.rektrs.com}"

curl --fail --silent --show-error --retry 5 --retry-all-errors \
  "https://${domain}/up"
echo
curl --fail --silent --show-error --retry 5 --retry-all-errors \
  --output /dev/null "https://${domain}/"
echo "Dokploy gateway, Laravel health endpoint and frontend responded successfully."
