#!/usr/bin/env bash
set -Eeuo pipefail

if [[ "${ALLOW_LEGACY_STAGING_BACKUP:-}" != "1" ]]; then
  echo "Legacy standalone backup is disabled by default. For Dokploy, configure Dokploy Volume Backups for PostgreSQL and application storage. Set ALLOW_LEGACY_STAGING_BACKUP=1 only when deliberately backing up an archived standalone Compose stack." >&2
  exit 64
fi

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_root"

env_file="$project_root/.env.staging"
[[ -f "$env_file" ]] || {
  echo "Missing .env.staging. Run deploy/staging/install.sh first." >&2
  exit 66
}

backup_parent="${1:-$project_root/backups}"
timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
backup_dir="$backup_parent/$timestamp"
mkdir -p "$backup_dir"
chmod 700 "$backup_parent" "$backup_dir"

compose=(docker compose --profile legacy-standalone --env-file "$env_file" -f compose.staging.yaml)
"${compose[@]}" exec -T postgres sh -lc \
  'PGPASSWORD="$SCHOOL_DB_PASSWORD" pg_dump --username school_app --dbname school --format=custom --no-owner --no-privileges' \
  > "$backup_dir/school.dump"

docker run --rm \
  -v rektrs-school-staging-storage:/source:ro \
  -v "$backup_dir:/backup" \
  alpine:3.22 \
  sh -c 'cd /source && tar -czf /backup/storage.tar.gz .'

(
  cd "$backup_dir"
  sha256sum school.dump storage.tar.gz > SHA256SUMS
)

echo "Backup created at $backup_dir"
echo "Back up .env.staging separately in an encrypted password manager or secret vault."

