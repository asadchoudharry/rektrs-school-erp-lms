#!/usr/bin/env bash
set -Eeuo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_root"

env_file="$project_root/.env.staging"
[[ -f "$env_file" ]] || {
  echo "Missing .env.staging. Run deploy/staging/install.sh first." >&2
  exit 66
}

set -a
# shellcheck disable=SC1090
source "$env_file"
set +a
compose=(docker compose --env-file "$env_file" -f compose.staging.yaml)

"${compose[@]}" ps
"${compose[@]}" exec -T app php artisan migrate:status
"${compose[@]}" exec -T valkey valkey-cli ping
curl --fail --silent --show-error --retry 5 --retry-all-errors \
  "https://${STAGING_DOMAIN}/up"
echo
curl --fail --silent --show-error --retry 5 --retry-all-errors \
  --output /dev/null "https://${STAGING_DOMAIN}/"
echo "Frontend, Laravel, PostgreSQL migrations and Valkey responded successfully."

