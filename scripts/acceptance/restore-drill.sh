#!/usr/bin/env bash
set -Eeuo pipefail
printf '%s\n' 'BLOCKED: isolated restore adapter is not implemented in slice 1; no database action performed.' >&2
exit 2
