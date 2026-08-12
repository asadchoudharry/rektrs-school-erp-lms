import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileAcademicYearRollover } from "../tools/data-reconciliation/reconcile_academic_year_rollover.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  operations,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  shell,
  styles,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_020000_create_academic_year_rollover_center.php"),
  read("apps/platform/app/Domain/AcademicYear/GovernedAcademicYearRollover.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/AcademicYearRolloverController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/academic-year-rollover-client.ts"),
  read("apps/mobile/lib/api/generated/academic_year_rollover_api.dart"),
  read("app/academic-year-rollover-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/ACADEMIC_YEAR_ROLLOVER_ACCEPTANCE.md"),
  read("docs/migration/ACADEMIC_YEAR_ROLLOVER_MAP.md"),
  read("tools/data-reconciliation/fixtures/academic-year-rollover-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("academic year rollover migration creates eight forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_academic_year_rollover_plans",
    "tenant_academic_year_rollover_readiness",
    "tenant_academic_year_rollover_decisions",
    "tenant_academic_year_rollover_approvals",
    "tenant_academic_year_rollover_chunks",
    "tenant_academic_year_rollover_reconciliations",
    "tenant_academic_year_rollover_rollbacks",
    "tenant_academic_year_rollover_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|student_number|roll_number|password|token)'/);
});

test("rollover plan, readiness and learner decisions fail closed", () => {
  assert.match(operations, /The rollover target must be a different academic session/);
  assert.match(operations, /expected_result_lock_count.*observed_result_lock_count/s);
  assert.match(operations, /open_finance_item_count.*=== 0/s);
  assert.match(operations, /unresolved_attendance_item_count.*=== 0/s);
  assert.match(operations, /structure_mapping_blocker_count.*=== 0/s);
  assert.match(operations, /Student decisions require a passed readiness snapshot/);
  assert.match(operations, /target_section_reference_hash/);
  assert.match(controller, /promote.*retain.*graduate.*transfer.*withdraw/s);
});

test("approval, execution, reconciliation and rollback preserve dual control and exact totals", () => {
  assert.match(operations, /hash_equals\(\$plan->requested_by_hash, \$actorHash\)/);
  assert.match(operations, /monotonic sequence, exact row classification and a balanced carry-forward ledger/);
  assert.match(operations, /ledger_debit_minor.*ledger_credit_minor/s);
  assert.match(operations, /sourceRows === \$targetRows/);
  assert.match(operations, /control_count.*passed_control_count/s);
  assert.match(operations, /blocking_item_count.*=== 0/s);
  assert.match(operations, /Final close requires the exact passed reconciliation report/);
  assert.match(operations, /original checkpoint, exact restored count and a different verifier/);
  assert.match(provider, /academic_year\.rollover\.approve/);
  assert.match(provider, /academic_year_worker/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eight rollover operations", () => {
  const paths = [
    "/api/v1/platform/academic-year-rollovers/plans",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/readiness",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/decisions",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/approval",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/chunks",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/reconciliations",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/completion",
    "/api/v1/platform/academic-year-rollovers/plans/{plan}/rollback",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const concrete = path.replace("{plan}", "${planId}");
    assert.ok(typescript.includes(concrete) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(path.replace("{plan}", "$planId")) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/academic-year-rollovers'\)/);
  assert.match(routes, /whereUuid\('plan'\)/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive rollover workspace covers the full governed journey", () => {
  for (const label of [
    "Close, promote & roll forward",
    "Run governed readiness",
    "Approve complete decision set",
    "Execute next bounded chunk",
    "Run reconciliation",
    "Approve final close",
    "Request dual-controlled rollback",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /AcademicYearRolloverWorkspace/);
  assert.match(shell, /academic-year-rollover/);
  assert.match(styles, /\.rollover-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 19 rows and 18 controls without claiming production", () => {
  const report = reconcileAcademicYearRollover(fixture);
  assert.equal(report.report_version, "academic-year-rollover-v1");
  assert.equal(report.summary.evidence_rows, 19);
  assert.equal(report.summary.checks, 18);
  assert.equal(report.summary.passed_checks, 18);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /19 evidence rows and passes 18\/18 controls/);
  assert.match(migrationMap, /ready_for_production: false/);
});

test("reconciliation rejects identity, readiness, self approval, sequence, ledger and rollback drift", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "learner@example.com";
  forged.readiness[0].open_finance_item_count = 1;
  forged.decisions[1].sequence = 1;
  forged.approvals[0].approved_by_hash = forged.approvals[0].requested_by_hash;
  forged.chunks[0].ledger_credit_minor -= 1;
  forged.reconciliations[0].blocking_item_count = 1;
  forged.rollbacks.push({
    plan_id: forged.plans[0].id,
    checkpoint_checksum: forged.plans[0].rollback_checkpoint_checksum,
    expected_restore_count: 6,
    observed_restore_count: 5,
    requested_by_hash: "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    verified_by_hash: "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa",
    restore_checksum: "bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb"
  });
  const report = reconcileAcademicYearRollover(forged);
  const issues = report.review_items.map((item) => item.issue_type);
  for (const issue of [
    "direct_identifier_or_secret",
    "readiness_control_failed",
    "decision_sequence_gap",
    "rollover_self_approval",
    "execution_chunk_control_drift",
    "reconciliation_blocker",
    "rollback_control_failed",
  ]) assert.ok(issues.includes(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("acceptance evidence preserves runtime, provider and approved-data gates", async () => {
  await access(new URL("docs/migration/phase-academic-year-rollover-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be\s+presented as an executed school-year rollover/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /ready_for_production: false/);
});
