#!/usr/bin/env bash
set -Eeuo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_root"

env_file="$project_root/.env.staging"
[[ -f "$env_file" ]] || {
  echo "Run deploy/staging/install.sh first." >&2
  exit 66
}

docker compose --env-file "$env_file" -f compose.staging.yaml exec app \
  php artisan platform:bootstrap-owner

