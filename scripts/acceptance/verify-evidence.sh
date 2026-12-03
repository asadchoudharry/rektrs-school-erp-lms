#!/usr/bin/env bash
set -Eeuo pipefail
printf '%s\n' 'BLOCKED: aggregate acceptance evidence verifier is deferred; G01 uses the existing canonical verifier.' >&2
exit 2
