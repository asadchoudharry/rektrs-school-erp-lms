#!/usr/bin/env bash
set -Eeuo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$project_root"

domain="${STAGING_DOMAIN:-staging.rektrs.com}"
acme_email="${ACME_EMAIL:-}"
env_file="$project_root/.env.staging"
compose=(docker compose --env-file "$env_file" -f compose.staging.yaml)

command -v docker >/dev/null || {
  echo "Docker is required. Install Docker Engine with the Compose plugin first." >&2
  exit 69
}
docker compose version >/dev/null || {
  echo "The Docker Compose plugin is required." >&2
  exit 69
}
command -v openssl >/dev/null || {
  echo "OpenSSL is required to generate staging secrets." >&2
  exit 69
}

if [[ ! -f "$env_file" ]]; then
  if [[ -z "$acme_email" ]]; then
    echo "Set ACME_EMAIL to a real administrator email, then run this script again." >&2
    echo "Example: ACME_EMAIL=admin@rektrs.com bash deploy/staging/install.sh" >&2
    exit 64
  fi

  umask 077
  app_key="base64:$(openssl rand -base64 32 | tr -d '\n')"
  postgres_password="$(openssl rand -hex 32)"
  school_password="$(openssl rand -hex 32)"
  cat > "$env_file" <<EOF
STAGING_DOMAIN=$domain
ACME_EMAIL=$acme_email
APP_KEY=$app_key
POSTGRES_ADMIN_PASSWORD=$postgres_password
SCHOOL_DB_PASSWORD=$school_password
OPENAI_API_KEY=
EOF
  chmod 600 "$env_file"
  echo "Created protected staging configuration at .env.staging."
else
  echo "Reusing the existing protected .env.staging file."
fi

"${compose[@]}" config --quiet
"${compose[@]}" build --pull app frontend
"${compose[@]}" up -d postgres valkey
"${compose[@]}" run --rm migrate
"${compose[@]}" up -d app worker scheduler frontend gateway

for _ in $(seq 1 30); do
  if "${compose[@]}" exec -T app php -r \
    'exit(@file_get_contents("http://127.0.0.1:8000/up") === false ? 1 : 0);' \
    >/dev/null 2>&1; then
    echo "Laravel staging runtime is healthy."
    break
  fi
  sleep 2
done

if ! "${compose[@]}" exec -T app php -r \
  'exit(@file_get_contents("http://127.0.0.1:8000/up") === false ? 1 : 0);'; then
  echo "The containers started, but Laravel did not become healthy. Run deploy/staging/healthcheck.sh." >&2
  exit 1
fi

echo
echo "Staging services are running for https://$domain"
echo "Next: bash deploy/staging/bootstrap-owner.sh"
echo "Keep .env.staging and the printed MFA recovery codes private."

