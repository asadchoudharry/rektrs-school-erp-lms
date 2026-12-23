#!/usr/bin/env bash
set -Eeuo pipefail

evidence_dir="${1:-artifacts/runtime-acceptance}"
expected_commit="${2:-${GITHUB_SHA:-}}"
expected_run_id="${3:-${GITHUB_RUN_ID:-}}"
repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

fail() {
    printf 'Runtime evidence rejected: %s\n' "$1" >&2
    exit 1
}

[[ -d "$evidence_dir" ]] || fail "evidence directory is missing"
if [[ -f "$evidence_dir/native-result.json" ]]; then
    exec node "$repo_root/scripts/acceptance/verify-native-runtime.mjs" "$evidence_dir" "$expected_commit" "$expected_run_id"
fi
[[ "$expected_commit" =~ ^[0-9a-f]{40}$ ]] || fail "expected commit must be a full lowercase SHA-1"
[[ "$expected_run_id" =~ ^[0-9]+$ ]] || fail "expected workflow run ID must be a non-local numeric ID"

required_files=(
    app-health.txt
    database-summary.txt
    images.txt
    migration-manifest.txt
    migration-status.txt
    result.env
    rls-policy-inventory.txt
    role-and-rls.txt
    runtime-acceptance.log
    scheduler-health.txt
    service-health.txt
    service-logs.txt
    services.txt
    valkey.txt
    worker-probe.txt
)

for required_file in "${required_files[@]}" SHA256SUMS; do
    [[ -s "$evidence_dir/$required_file" ]] || fail "$required_file is missing or empty"
done

actual_checksum_files="$({ awk '{ print $2 }' "$evidence_dir/SHA256SUMS" || true; } | LC_ALL=C sort)"
expected_checksum_files="$(printf '%s\n' "${required_files[@]}" | LC_ALL=C sort)"
[[ "$actual_checksum_files" == "$expected_checksum_files" ]] || fail "checksum manifest does not cover the exact evidence contract"

(
    cd "$evidence_dir"
    sha256sum --check --strict SHA256SUMS >/dev/null
) || fail "SHA-256 verification failed"

result_value() {
    local key="$1"
    local values=()

    mapfile -t values < <(awk -F= -v key="$key" '$1 == key { sub(/^[^=]*=/, ""); print }' "$evidence_dir/result.env")
    (( ${#values[@]} == 1 )) || fail "result.env must contain exactly one $key value"
    printf '%s' "${values[0]}"
}

[[ "$(result_value schema_version)" == "2" ]] || fail "unsupported evidence schema"
[[ "$(result_value evidence_contract)" == "r1h" ]] || fail "unsupported evidence contract"
[[ "$(result_value status)" == "passed" ]] || fail "runtime gate did not pass"

for exit_field in exit_code gate_exit_code evidence_exit_code checksum_exit_code; do
    [[ "$(result_value "$exit_field")" == "0" ]] || fail "$exit_field is non-zero"
done

actual_commit="$(result_value commit_sha)"
actual_run_id="$(result_value workflow_run_id)"
[[ "$actual_commit" == "$expected_commit" ]] || fail "evidence commit does not match the expected source"
[[ "$actual_run_id" == "$expected_run_id" ]] || fail "evidence workflow run does not match the expected run"
[[ "$actual_run_id" != "local" ]] || fail "local evidence cannot be promoted"

expected_compose_project="school-erp-${expected_run_id}-${expected_commit:0:12}"
[[ "$(result_value compose_project)" == "$expected_compose_project" ]] \
    || fail "compose project is not isolated to the expected run and commit"

for required_file in "${required_files[@]}"; do
    if grep -Fqi "Not reached because the acceptance gate failed earlier." "$evidence_dir/$required_file"; then
        fail "$required_file contains placeholder evidence"
    fi
done

grep -Fq "Runtime acceptance commit: $expected_commit" "$evidence_dir/runtime-acceptance.log" \
    || fail "runtime log is not bound to the expected commit"
grep -Fq "Runtime acceptance compose project: $expected_compose_project" "$evidence_dir/runtime-acceptance.log" \
    || fail "runtime log is not bound to the isolated compose project"
grep -Fq "Runtime acceptance completed." "$evidence_dir/runtime-acceptance.log" \
    || fail "runtime log does not contain a completed gate"

grep -Eiq '(pgsql|PostgreSQL)' "$evidence_dir/database-summary.txt" \
    || fail "database summary does not prove a PostgreSQL connection"

expected_manifest="$(mktemp)"
expected_migrations="$(mktemp)"
actual_migrations="$(mktemp)"
expected_tenant_tables="$(mktemp)"
actual_tenant_tables="$(mktemp)"
trap 'rm -f "$expected_manifest" "$expected_migrations" "$actual_migrations" "$expected_tenant_tables" "$actual_tenant_tables"' EXIT

find "$repo_root/apps/platform/database/migrations" \
    -maxdepth 1 \
    -type f \
    -name '*.php' \
    -print0 \
    | LC_ALL=C sort -z \
    | xargs -0 sha256sum \
    | sed "s#${repo_root}/##" \
    > "$expected_manifest"

cmp -s "$expected_manifest" "$evidence_dir/migration-manifest.txt" \
    || fail "migration name/hash manifest does not match the expected source"

sed -E 's#^[0-9a-f]{64}[[:space:]]+apps/platform/database/migrations/##; s#[.]php$##' \
    "$expected_manifest" \
    > "$expected_migrations"
grep -Eo '[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-z0-9_]+' \
    "$evidence_dir/migration-status.txt" \
    | LC_ALL=C sort -u \
    > "$actual_migrations"

cmp -s "$expected_migrations" "$actual_migrations" \
    || fail "migration status does not contain the exact expected migration set"
[[ "$(result_value migration_count)" == "$(wc -l < "$expected_migrations" | tr -d '[:space:]')" ]] \
    || fail "result migration count does not match the source manifest"
if grep -Eiq '(^|[^[:alpha:]])pending([^[:alpha:]]|$)' "$evidence_dir/migration-status.txt"; then
    fail "migration status contains pending migrations"
fi

mapfile -t role_lines < <(awk 'NF > 0' "$evidence_dir/role-and-rls.txt")
(( ${#role_lines[@]} == 1 )) || fail "role evidence must contain exactly one application-role result"
[[ "${role_lines[0]}" == "school_app|f|f" ]] \
    || fail "database role is privileged or is not school_app"

rls_line_count="$(awk 'NF > 0 { count++ } END { print count + 0 }' "$evidence_dir/rls-policy-inventory.txt")"
(( rls_line_count > 0 )) || fail "RLS inventory contains no tenant tables"
rls_unique_count="$(cut -d'|' -f1 "$evidence_dir/rls-policy-inventory.txt" | LC_ALL=C sort -u | wc -l | tr -d '[:space:]')"
[[ "$rls_unique_count" == "$rls_line_count" ]] || fail "RLS inventory contains duplicate tenant tables"
node "$repo_root/scripts/expected-tenant-tables.mjs" > "$expected_tenant_tables"
cut -d'|' -f1 "$evidence_dir/rls-policy-inventory.txt" | LC_ALL=C sort -u > "$actual_tenant_tables"
if ! cmp -s "$expected_tenant_tables" "$actual_tenant_tables"; then
    printf 'Expected tenant tables missing from RLS inventory:\n' >&2
    comm -23 "$expected_tenant_tables" "$actual_tenant_tables" >&2
    printf 'Unexpected tenant tables in RLS inventory:\n' >&2
    comm -13 "$expected_tenant_tables" "$actual_tenant_tables" >&2
    printf 'Expected source tenant table count: %s\n' "$(wc -l < "$expected_tenant_tables" | tr -d '[:space:]')" >&2
    printf 'Actual RLS inventory table count: %s\n' "$(wc -l < "$actual_tenant_tables" | tr -d '[:space:]')" >&2
    fail "RLS inventory does not enumerate the exact tenant-table source manifest"
fi
canonical_policy_predicate="((tenant_id)::text=nullif(current_setting('app.tenant_id'::text,true),''::text))"
awk -F'|' -v predicate="$canonical_policy_predicate" '
    NF != 9 ||
    $1 !~ /^[a-z][a-z0-9_]*$/ ||
    $2 != "t" ||
    $3 != "t" ||
    $4 != "1" ||
    $5 != "tenant_isolation" ||
    $6 != "PERMISSIVE" ||
    $7 != "ALL" ||
    $8 != predicate ||
    $9 != predicate { exit 1 }
' "$evidence_dir/rls-policy-inventory.txt" \
    || fail "one or more tenant tables lack the exact canonical forced-RLS policy"

expected_services=$'app|running|healthy\npostgres|running|healthy\nscheduler|running|healthy\nvalkey|running|healthy\nworker|running|healthy'
actual_services="$(LC_ALL=C sort "$evidence_dir/service-health.txt")"
[[ "$actual_services" == "$expected_services" ]] \
    || fail "persistent app, database, scheduler, Valkey and worker lifecycle evidence is incomplete"

grep -Eq '^worker-probe\|processed\|[0-9a-f]{64}$' "$evidence_dir/worker-probe.txt" \
    || fail "persistent worker receipt is missing or malformed"
grep -Fq 'model:prune' "$evidence_dir/scheduler-health.txt" \
    || fail "scheduler command inventory is missing"

image_count="$(awk 'NF > 0 { count++ } END { print count + 0 }' "$evidence_dir/images.txt")"
(( image_count >= 3 )) || fail "immutable image inventory is incomplete"
awk -F'|' '
    NF != 3 ||
    $1 == "" ||
    $2 !~ /^sha256:[0-9a-f]{64}$/ ||
    ($3 != "local" && $3 !~ /@sha256:[0-9a-f]{64}/) { exit 1 }
' "$evidence_dir/images.txt" || fail "image inventory contains a mutable or malformed identity"
awk -F'|' '
    ($1 ~ /(^|\/)postgres:/ || $1 ~ /(^|\/)valkey:/) && $3 !~ /@sha256:[0-9a-f]{64}/ { exit 1 }
' "$evidence_dir/images.txt" || fail "PostgreSQL or Valkey image lacks an immutable repository digest"

valkey_result="$(tr -d '[:space:]' < "$evidence_dir/valkey.txt")"
[[ "$valkey_result" == "PONG" ]] || fail "Valkey health result is not PONG"

printf 'Runtime evidence verified for commit %s and workflow run %s.\n' "$expected_commit" "$expected_run_id"
