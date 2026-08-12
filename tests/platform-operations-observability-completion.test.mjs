import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcilePlatformOperations } from "../tools/data-reconciliation/reconcile_platform_operations.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  serviceHealth,
  queueHealth,
  openIncident,
  transitionIncident,
  requestRunbook,
  approveRunbook,
  restoreVerification,
  reconcileAction,
  policy,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  delivery,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_29_070000_complete_platform_operations_observability.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/RecordServiceHealthSnapshot.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/RecordQueueHealthSnapshot.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/OpenPlatformIncident.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/TransitionPlatformIncident.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/RequestOperationalRunbook.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/ApproveOperationalRunbook.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/RecordRestoreVerification.php"),
  read("apps/platform/app/Domain/PlatformOperations/Actions/RecordPlatformOperationsReconciliation.php"),
  read("apps/platform/app/Domain/PlatformOperations/Support/OperationsPolicyCatalog.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/PlatformOperationsController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/platform-operations-client.ts"),
  read("apps/mobile/lib/api/generated/platform_operations_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_2_PLATFORM_OPERATIONS_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_PLATFORM_OPERATIONS_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-platform-operations-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("operations migration forces tenant RLS across every control table", () => {
  for (const table of [
    "operations_service_health_snapshots",
    "operations_queue_health_snapshots",
    "operations_incidents",
    "operations_incident_events",
    "operations_action_requests",
    "operations_restore_verifications",
    "operations_audit_receipts",
    "operations_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|raw_payload|access_token|ip_address)'/);
});

test("service health derives SLI, SLO status and burn from server policy", () => {
  assert.match(policy, /SERVICE_POLICIES/);
  assert.match(policy, /availability_basis_points/);
  assert.match(serviceHealth, /intdiv\(\$successCount \* 10000/);
  assert.match(serviceHealth, /10000 - \$availability/);
  assert.match(serviceHealth, /error_budget_burn_basis_points/);
  assert.match(serviceHealth, /fast_burn/);
  assert.match(serviceHealth, /Observation key was replayed with different health evidence/);
  assert.doesNotMatch(controller, /target_availability_basis_points.*validate/s);
});

test("queue health uses named thresholds and treats dead letters as blocked", () => {
  assert.match(policy, /QUEUE_POLICIES/);
  assert.match(queueHealth, /dead_letter_count.*> 0/s);
  assert.match(queueHealth, /'blocked'/);
  assert.match(queueHealth, /depth_threshold/);
  assert.match(queueHealth, /age_threshold_seconds/);
  assert.match(queueHealth, /Queue observation was replayed with different evidence/);
});

test("incident timeline is strict, owned and resolution requires postmortem evidence", () => {
  assert.match(openIncident, /'status' => 'open'/);
  assert.match(openIncident, /'transition' => 'opened'/);
  assert.match(transitionIncident, /open.*investigating/s);
  assert.match(transitionIncident, /investigating.*monitoring/s);
  assert.match(transitionIncident, /monitoring.*resolved/s);
  assert.match(transitionIncident, /Resolution evidence is required/);
  assert.match(transitionIncident, /postmortem_due_at/);
  assert.match(transitionIncident, /incident_commander_hash/);
});

test("operational runbooks are allowlisted, expiring and maker-checker", () => {
  for (const actionType of ["queue_replay", "webhook_replay", "cache_purge", "tenant_restore", "maintenance_mode"]) {
    assert.match(policy, new RegExp(actionType));
  }
  assert.match(requestRunbook, /resourceHash/);
  assert.match(requestRunbook, /dry_run_checksum/);
  assert.match(requestRunbook, /rollback_plan_checksum/);
  assert.match(requestRunbook, /pending_approval/);
  assert.match(approveRunbook, /request and approval require different actors/);
  assert.match(approveRunbook, /approved_for_execution/);
  assert.doesNotMatch(approveRunbook, /'status' => 'executed'/);
});

test("restore and audit evidence remain exact, dual-control and non-production", () => {
  assert.match(restoreVerification, /MAX_RPO_SECONDS = 300/);
  assert.match(restoreVerification, /MAX_RTO_SECONDS = 1800/);
  assert.match(restoreVerification, /Restore execution and verification require different actors/);
  assert.match(restoreVerification, /source_row_count.*restored_row_count/s);
  assert.match(restoreVerification, /control_totals_match/);
  assert.match(migration, /operations_audit_receipts/);
  assert.match(reconcileAction, /ready_for_production|blocking_item_count|status/s);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eight matching operations", () => {
  const paths = [
    "/api/v1/platform/operations/service-health",
    "/api/v1/platform/operations/queue-health",
    "/api/v1/platform/operations/incidents",
    "/api/v1/platform/operations/incidents/{incident}/transitions",
    "/api/v1/platform/operations/runbook-requests",
    "/api/v1/platform/operations/runbook-requests/{runbookRequest}/approval",
    "/api/v1/platform/operations/restore-verifications",
    "/api/v1/platform/operations/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path));
  for (const route of [
    "platform/operations/service-health",
    "platform/operations/queue-health",
    "platform/operations/incidents",
    "platform/operations/runbook-requests",
    "platform/operations/restore-verifications",
    "platform/operations/reconciliations",
  ]) {
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const method of [
    "recordServiceHealth",
    "recordQueueHealth",
    "openPlatformIncident",
    "transitionPlatformIncident",
    "requestOperationalRunbook",
    "approveOperationalRunbook",
    "recordRestoreVerification",
    "recordOperationsReconciliation",
  ]) {
    assert.match(controller + typescript + dart, new RegExp(method));
  }
  assert.match(routes, /prefix\('v1\/platform\/operations'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.operations\.observe/);
  assert.match(provider, /platform\.operations\.actions\.approve/);
});

test("Operations Control Center exposes every governed control surface", () => {
  for (const label of [
    "Operations control center",
    "SLI, SLO & error budgets",
    "Queue & worker truth",
    "Governed incident timeline",
    "Runbook approval queue",
    "Recovery & audit evidence",
    "Source evidence only — runtime telemetry pending",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /setHealthStamp/);
  assert.match(workspace, /setIncidentState/);
  assert.match(workspace, /setRunbookState/);
  assert.match(workspace, /setRestoreState/);
  assert.match(workspace, /setReconciliationState/);
  assert.match(delivery, /Platform operations and observability completion/);
  assert.match(delivery, /Platform operations and observability completion[\s\S]*state: "Source complete"/);
});

test("sanitized operations rehearsal passes 36 rows and 16 controls", () => {
  const report = reconcilePlatformOperations(fixture);
  assert.equal(report.report_version, "phase-2-platform-operations-v1");
  assert.equal(report.summary.source_rows, 36);
  assert.equal(report.summary.target_rows, 36);
  assert.equal(report.summary.checks, 16);
  assert.equal(report.summary.passed_checks, 16);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.incidents, 2);
  assert.equal(report.summary.approved_runbooks, 2);
  assert.equal(report.summary.verified_restores, 2);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation blocks privacy leaks, SLO drift, invalid incidents, self approval, weak restores and orphan audit", () => {
  const forged = structuredClone(fixture);
  forged.service_snapshots[0].email = "forbidden@example.test";
  forged.service_snapshots[1].availability_basis_points -= 1;
  forged.incident_events[1].from_status = "none";
  forged.action_requests[1].approved_by_hash = forged.action_requests[1].requested_by_hash;
  forged.restore_verifications[0].verified_by_hash = forged.restore_verifications[0].executed_by_hash;
  forged.audit_receipts[0].aggregate_id = "missing-aggregate";
  const report = reconcilePlatformOperations(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  for (const issue of [
    "direct_identifier_or_secret",
    "sli_math_drift",
    "invalid_incident_timeline",
    "runbook_self_approval",
    "restore_verification_failed",
    "orphan_audit_receipt",
  ]) {
    assert.ok(report.review_items.some((item) => item.issue_type === issue), issue);
  }
});

test("acceptance and migration map keep runtime observability explicitly open", async () => {
  for (const file of [
    "docs/PHASE_2_PLATFORM_OPERATIONS_ACCEPTANCE.md",
    "docs/migration/PHASE_2_PLATFORM_OPERATIONS_MAP.md",
    "docs/migration/phase-2-platform-operations-sample-rehearsal-report.json",
    "packages/api-contracts/generated/typescript/platform-operations-client.ts",
    "apps/mobile/lib/api/generated/platform_operations_api.dart",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as live telemetry/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not\s+ready for production\*\*/);
});
