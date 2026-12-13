#!/usr/bin/env bash
set -Eeuo pipefail

cat >&2 <<'EOF'
The standalone Caddy/Compose staging installer is retired and intentionally disabled.
This VPS uses Dokploy. Deploy only through INSTALL-DOKPLOY.md with
./compose.dokploy.yaml on the staging branch. Do not bind host ports 80/443
or start compose.staging.yaml alongside Dokploy/Traefik.
EOF
exit 64
