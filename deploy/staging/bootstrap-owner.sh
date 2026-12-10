#!/usr/bin/env bash
set -Eeuo pipefail

cat >&2 <<'EOF'
The standalone Compose bootstrap helper is retired and intentionally disabled.
Open the Dokploy app service terminal for the staging deployment and run:
  php artisan platform:bootstrap-owner
EOF
exit 64
