#!/usr/bin/env bash
set -Eeuo pipefail

# The same canonical entry point owns both isolated execution backends. Native
# evidence has an explicit local-only contract; it never masquerades as images.
runtime_backend="${RUNTIME_BACKEND:-auto}"
case "$runtime_backend" in
    auto) command -v docker >/dev/null 2>&1 && runtime_backend=docker || runtime_backend=native ;;
    docker|native) ;;
    *) printf 'Unsupported runtime backend: %s\n' "$runtime_backend" >&2; exit 64 ;;
esac
if [[ "$runtime_backend" == native ]]; then
    exec node "$(dirname "${BASH_SOURCE[0]}")/acceptance/native-runtime.mjs"
fi

evidence_dir="${RUNTIME_EVIDENCE_DIR:-artifacts/runtime-acceptance}"
started_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
commit_sha="${GITHUB_SHA:-$(git rev-parse HEAD 2>/dev/null || true)}"
workflow_run_id="${GITHUB_RUN_ID:-local}"

if [[ ! "$commit_sha" =~ ^[0-9a-f]{40}$ ]]; then
    commit_sha="unknown"
fi

compose_project="school-erp-${workflow_run_id}-${commit_sha:0:12}"
compose_project="${compose_project//[^a-zA-Z0-9_-]/-}"
compose=(docker compose --project-name "$compose_project" -f compose.runtime.yaml)

mkdir -p "$evidence_dir"
: > "$evidence_dir/runtime-acceptance.log"

find apps/platform/database/migrations \
    -maxdepth 1 \
    -type f \
    -name '*.php' \
    -print0 \
    | LC_ALL=C sort -z \
    | xargs -0 sha256sum \
    > "$evidence_dir/migration-manifest.txt"

cleanup_environment() {
    "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true
}

record_service_health() {
    : > "$evidence_dir/service-health.txt"

    for service in app postgres scheduler valkey worker; do
        local container_id state health
        container_id="$("${compose[@]}" ps -q "$service")"
        [[ -n "$container_id" ]] || return 1
        state="$(docker inspect --format '{{.State.Status}}' "$container_id")"
        health="$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$container_id")"
        printf '%s|%s|%s\n' "$service" "$state" "$health" \
            >> "$evidence_dir/service-health.txt"
    done
}

record_image_inventory() {
    : > "$evidence_dir/images.txt"

    while IFS= read -r image_reference; do
        [[ -n "$image_reference" ]] || continue
        local image_id repo_digests
        image_id="$(docker image inspect --format '{{.Id}}' "$image_reference")"
        repo_digests="$(docker image inspect --format '{{join .RepoDigests ","}}' "$image_reference")"
        [[ -n "$repo_digests" ]] || repo_digests="local"
        printf '%s|%s|%s\n' "$image_reference" "$image_id" "$repo_digests" \
            >> "$evidence_dir/images.txt"
    done < <("${compose[@]}" config --images | LC_ALL=C sort -u)
}

cleanup_environment
trap cleanup_environment EXIT INT TERM

run_acceptance_gate() {
    set -Eeuo pipefail

    printf 'Runtime acceptance commit: %s\n' "$commit_sha"
    printf 'Runtime acceptance started: %s\n' "$started_at"
    printf 'Runtime acceptance compose project: %s\n' "$compose_project"

    "${compose[@]}" build app
    "${compose[@]}" up -d postgres valkey
    "${compose[@]}" run --rm migrate
    "${compose[@]}" run --rm app php artisan about
    "${compose[@]}" run --rm app php artisan config:cache
    "${compose[@]}" run --rm app php artisan route:list --except-vendor
    "${compose[@]}" run --rm test
    "${compose[@]}" run --rm app php artisan migrate:rollback --step=1 --force
    "${compose[@]}" run --rm migrate
    "${compose[@]}" up -d app worker scheduler

    for _ in $(seq 1 30); do
        if [[ "$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$("${compose[@]}" ps -q app)")" == "healthy" ]]; then
            break
        fi
        sleep 2
    done

    curl --fail --silent --show-error --retry 5 --retry-all-errors \
        http://127.0.0.1:8000/up \
        > "$evidence_dir/app-health.txt"
    "${compose[@]}" exec -T scheduler php artisan schedule:list \
        > "$evidence_dir/scheduler-health.txt"

    worker_tenant_id="00000000-0000-7000-8000-000000000041"
    worker_probe_key="runtime-worker-${workflow_run_id}-${commit_sha}"
    "${compose[@]}" exec -T app php artisan runtime:worker-probe \
        "$worker_tenant_id" "$worker_probe_key" --dispatch
    "${compose[@]}" exec -T app php artisan runtime:worker-probe \
        "$worker_tenant_id" "$worker_probe_key" --wait=30 \
        | tee "$evidence_dir/worker-probe.txt"

    "${compose[@]}" run --rm app php artisan migrate:status \
        | tee "$evidence_dir/migration-status.txt"
    "${compose[@]}" run --rm app php artisan db:show --counts \
        | tee "$evidence_dir/database-summary.txt"
    "${compose[@]}" exec -T postgres psql \
        --username school_app \
        --dbname school \
        --no-align \
        --tuples-only \
        --field-separator '|' \
        --command "SELECT current_user, rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user;" \
        | tee "$evidence_dir/role-and-rls.txt"
    "${compose[@]}" exec -T postgres psql \
        --username school_app \
        --dbname school \
        --no-align \
        --tuples-only \
        --field-separator '|' \
        --command "SELECT tables.table_name, classes.relrowsecurity, classes.relforcerowsecurity, count(policies.policyname), coalesce(max(policies.policyname), ''), coalesce(max(policies.permissive), ''), coalesce(max(policies.cmd), ''), coalesce(regexp_replace(lower(max(policies.qual)), '[[:space:]]+', '', 'g'), ''), coalesce(regexp_replace(lower(max(policies.with_check)), '[[:space:]]+', '', 'g'), '') FROM (SELECT DISTINCT table_schema, table_name FROM information_schema.columns WHERE table_schema = current_schema() AND column_name = 'tenant_id') tables JOIN pg_namespace namespaces ON namespaces.nspname = tables.table_schema JOIN pg_class classes ON classes.relnamespace = namespaces.oid AND classes.relname = tables.table_name AND classes.relkind = 'r' LEFT JOIN pg_policies policies ON policies.schemaname = tables.table_schema AND policies.tablename = tables.table_name GROUP BY tables.table_name, classes.relrowsecurity, classes.relforcerowsecurity ORDER BY tables.table_name;" \
        | tee "$evidence_dir/rls-policy-inventory.txt"
    "${compose[@]}" exec -T valkey valkey-cli ping \
        | tee "$evidence_dir/valkey.txt"
    record_service_health
    record_image_inventory
    printf 'Runtime acceptance completed.\n'
}

capture_evidence() {
    local gate_exit_code="$1"
    local evidence_exit_code=0
    local checksum_exit_code=0
    local final_exit_code="$gate_exit_code"
    local status="failed"

    set +e
    "${compose[@]}" ps -a --no-trunc > "$evidence_dir/services.txt" 2>&1
    (( $? == 0 )) || evidence_exit_code=1
    "${compose[@]}" logs --no-color > "$evidence_dir/service-logs.txt" 2>&1
    (( $? == 0 )) || evidence_exit_code=1

    for required_file in \
        app-health.txt \
        database-summary.txt \
        images.txt \
        migration-manifest.txt \
        migration-status.txt \
        rls-policy-inventory.txt \
        role-and-rls.txt \
        scheduler-health.txt \
        service-health.txt \
        worker-probe.txt \
        valkey.txt; do
        if [[ ! -f "$evidence_dir/$required_file" ]]; then
            printf 'Not reached because the acceptance gate failed earlier.\n' \
                > "$evidence_dir/$required_file"
        fi
    done

    if (( gate_exit_code == 0 && evidence_exit_code != 0 )); then
        final_exit_code=1
    fi

    if (( final_exit_code == 0 )); then
        status="passed"
    fi

    write_result() {
        printf '%s\n' \
            "schema_version=2" \
            "evidence_contract=r1h" \
            "status=$status" \
            "exit_code=$final_exit_code" \
            "gate_exit_code=$gate_exit_code" \
            "evidence_exit_code=$evidence_exit_code" \
            "checksum_exit_code=$checksum_exit_code" \
            "commit_sha=$commit_sha" \
            "workflow_run_id=$workflow_run_id" \
            "compose_project=$compose_project" \
            "migration_count=$(wc -l < "$evidence_dir/migration-manifest.txt" | tr -d '[:space:]')" \
            "started_at_utc=$started_at" \
            "completed_at_utc=$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
            > "$evidence_dir/result.env"
    }

    write_result

    (
        cd "$evidence_dir" || exit 1
        sha256sum \
            database-summary.txt \
            app-health.txt \
            images.txt \
            migration-manifest.txt \
            migration-status.txt \
            result.env \
            rls-policy-inventory.txt \
            role-and-rls.txt \
            runtime-acceptance.log \
            scheduler-health.txt \
            service-health.txt \
            service-logs.txt \
            services.txt \
            valkey.txt \
            worker-probe.txt \
            > SHA256SUMS
    )
    checksum_exit_code=$?
    if (( checksum_exit_code != 0 )); then
        final_exit_code=1
        status="failed"
        write_result
        (
            cd "$evidence_dir" || exit 1
            sha256sum \
                database-summary.txt \
                app-health.txt \
                images.txt \
                migration-manifest.txt \
                migration-status.txt \
                result.env \
                rls-policy-inventory.txt \
                role-and-rls.txt \
                runtime-acceptance.log \
                scheduler-health.txt \
                service-health.txt \
                service-logs.txt \
                services.txt \
                valkey.txt \
                worker-probe.txt \
                > SHA256SUMS
        ) || true
    fi

    return "$final_exit_code"
}

set +e
run_acceptance_gate 2>&1 | tee -a "$evidence_dir/runtime-acceptance.log"
gate_exit_code=${PIPESTATUS[0]}
set -e

set +e
capture_evidence "$gate_exit_code"
final_exit_code=$?
set -e

cleanup_environment
trap - EXIT INT TERM
exit "$final_exit_code"
