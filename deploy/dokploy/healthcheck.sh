#!/usr/bin/env bash
set -Eeuo pipefail

domain="${STAGING_DOMAIN:-staging.rektrs.com}"

# Print only non-sensitive network/edge headers when a staging probe fails.
# Never dump Set-Cookie, Authorization, session tokens or response bodies.
probe() {
  local path="$1"
  local label="$2"
  local headers status
  headers="$(mktemp)"
  if status="$(curl \
    --fail-with-body --silent --show-error \
    --connect-timeout 5 --max-time 10 \
    --retry 5 --retry-all-errors \
    --dump-header "$headers" --output /dev/null \
    --write-out "%{http_code}" \
    "https://${domain}${path}")"; then
    printf '%s: HTTP %s\n' "$label" "$status"
    rm -f "$headers"
    return 0
  fi
  printf '%s: failed (last HTTP %s). Safe response headers follow:\n' "$label" "${status:-unknown}" >&2
  grep -Ei '^(HTTP/|server:|via:|cf-ray:|x-request-id:|x-cache:|x-vercel-id:|content-type:)' "$headers" >&2 || true
  rm -f "$headers"
  return 1
}

result=0
probe "/up" "Laravel health" || result=1
probe "/" "School homepage" || result=1
probe "/start-school" "School registration" || result=1
probe "/school/get-started" "School Day-One workspace" || result=1
probe "/school/academic-setup" "School owner pre-launch setup" || result=1
probe "/dashboard" "School frontend" || result=1

if [[ "$result" -ne 0 ]]; then
  echo "Dokploy health gate failed. Investigate the edge/gateway response before promotion." >&2
  exit 1
fi

echo "Dokploy gateway, Laravel health endpoint and frontend responded successfully."
