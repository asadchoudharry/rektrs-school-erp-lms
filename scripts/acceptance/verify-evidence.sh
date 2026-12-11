#!/usr/bin/env bash
set -Eeuo pipefail
exec node "$(dirname "${BASH_SOURCE[0]}")/verify.mjs" "$@"
