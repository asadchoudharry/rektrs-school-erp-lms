#!/usr/bin/env bash
set -Eeuo pipefail

command -v openssl >/dev/null || {
  echo "OpenSSL is required to generate staging secrets." >&2
  exit 69
}

printf 'STAGING_DOMAIN=staging.rektrs.com\n'
printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32 | tr -d '\n')"
printf 'POSTGRES_ADMIN_PASSWORD=%s\n' "$(openssl rand -hex 32)"
printf 'SCHOOL_DB_PASSWORD=%s\n' "$(openssl rand -hex 32)"
printf 'OPENAI_API_KEY=\n'
