import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileReleaseReadiness } from "../tools/data-reconciliation/reconcile_release_readiness.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  workspace,
  shell,
  product,
  delivery,
  migration,
  routes,
  controller,
  rehearsalAction,
  evidenceAction,
  restoreAction,
  candidateAction,
  cutoverAction,
  decisionAction,
  openapi,
  webClient,
  dartClient,
  acceptance,
  migrationMap,
  runbook,
  fixtureText,
] = await Promise.all([
  read("../app/release-workspace.tsx"),
  read("../app/platform-shell.tsx"),
  read("../app/product-data.ts"),
  read("../app/delivery-data.ts"),
  read("../apps/platform/database/migrations/2026_07_29_020000_create_release_readiness.php"),
  read("../apps/platform/routes/api.php"),
  read("../apps/platform/app/Http/Controllers/Api/V1/Release/ReleaseOperationsController.php"),
  read("../apps/platform/app/Domain/Release/Actions/RecordReleaseMigrationRehearsal.php"),
  read("../apps/platform/app/Domain/Release/Actions/RecordReleaseEvidenceRun.php"),
  read("../apps/platform/app/Domain/Release/Actions/RecordReleaseRestoreDrill.php"),
  read("../apps/platform/app/Domain/Release/Actions/PrepareReleaseCandidate.php"),
  read("../apps/platform/app/Domain/Release/Actions/CreateReleaseCutoverPlan.php"),
  read("../apps/platform/app/Domain/Release/Actions/DecideProductionRelease.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/release-readiness-client.ts"),
  read("../apps/mobile/lib/api/generated/release_readiness_api.dart"),
  read("../docs/PHASE_10_ACCEPTANCE.md"),
  read("../docs/migration/PHASE_10_RELEASE_READINESS_MAP.md"),
  read("../docs/runbooks/CUTOVER_AND_ROLLBACK.md"),
  read("../tools/data-reconciliation/fixtures/smart-school-release-readiness-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Production Readiness Center is a dedicated visible Phase 10 workspace", () => {
  assert.match(product, /id: "release"/);
  assert.match(shell, /<ReleaseWorkspace/);
  assert.match(shell, /const isReleaseSuite = active === "release"/);
  for (const label of ["Migration rehearsal", "Hardening & SLO", "UAT & evidence", "Cutover & rollback"]) {
    assert.match(workspace, new RegExp(label.replace("&", "\\&")));
  }
  assert.match(workspace, /Source-complete is not production-ready/);
  assert.match(workspace, /Live cutover cannot be triggered from this review UI/);
  assert.match(delivery, /title: "Academic foundation & SIS"[\s\S]*status: "In progress"/);
});

test("release migration creates nine tenant-isolated governance tables", () => {
  for (const table of [
    "release_migration_rehearsals",
    "release_migration_control_totals",
    "release_evidence_runs",
    "release_restore_drills",
    "release_uat_signoffs",
    "release_candidates",
    "release_cutover_plans",
    "release_cutover_steps",
    "release_decisions",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("migration and hardening actions are idempotent, exact and fail closed", () => {
  assert.match(rehearsalAction, /where\('rehearsal_key'/);
  assert.match(rehearsalAction, /source_row_count.*target_row_count/s);
  assert.match(rehearsalAction, /control_count.*passed_control_count/s);
  assert.match(rehearsalAction, /blocking_item_count.*=== 0/s);
  assert.match(evidenceAction, /foreign_tenant_access_count.*=== 0/s);
  assert.match(evidenceAction, /critical_failure_count.*=== 0/s);
  assert.match(candidateAction, /status !== 'reconciled'/);
  assert.match(candidateAction, /evidence_manifest_checksum/);
});

test("restore, release and cutover governance require current evidence and actor separation", () => {
  assert.match(restoreAction, /Restore execution and verification require different actors/);
  assert.match(restoreAction, /measured_rpo_seconds.*<= 900/s);
  assert.match(restoreAction, /measured_rto_seconds.*<= 7200/s);
  assert.match(restoreAction, /control_totals_match/);
  assert.match(cutoverAction, /evidence_expires_at->isPast/);
  assert.match(cutoverAction, /rollback_plan_checksum/);
  assert.match(decisionAction, /Release preparation and go-live decision require different actors/);
  assert.match(decisionAction, /Expired release evidence fails closed/);
});

test("go decision requires UAT, restore, security and executable runtime proof", () => {
  for (const cohort of [
    "institution_administrator",
    "teacher_examination",
    "finance_admissions",
    "student_guardian",
  ]) {
    assert.match(decisionAction, new RegExp(cohort));
  }
  assert.match(decisionAction, /cross_tenant_security/);
  assert.match(decisionAction, /runtime_acceptance/);
  assert.match(decisionAction, /Production release fails closed until UAT, restore, cross-tenant security and runtime evidence all pass/);
  assert.doesNotMatch(workspace, /triggerLiveCutover|deployProduction|executeProductionMigration/);
});

test("Laravel routes, OpenAPI, TypeScript and Dart expose the same seven release operations", () => {
  const paths = [
    "/api/v1/release/migration-rehearsals",
    "/api/v1/release/evidence-runs",
    "/api/v1/release/restore-drills",
    "/api/v1/release/uat-signoffs",
    "/api/v1/release/migration-rehearsals/{rehearsal}/candidates",
    "/api/v1/release/candidates/{candidate}/cutover-plans",
    "/api/v1/release/candidates/{candidate}/cutover-plans/{plan}/decision",
  ];
  for (const path of paths) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{")));
  }
  for (const route of ["migration-rehearsals", "evidence-runs", "restore-drills", "uat-signoffs", "cutover-plans"]) {
    assert.match(routes, new RegExp(route));
  }
  for (const operation of [
    "recordMigrationRehearsal",
    "recordEvidenceRun",
    "recordRestoreDrill",
    "signOffUat",
    "prepareCandidate",
    "createCutoverPlan",
    "decideProductionRelease",
  ]) {
    assert.match(controller + webClient + dartClient, new RegExp(operation));
  }
});

test("sanitized Phase 10 rehearsal passes 48 rows and 15 controls without claiming production readiness", () => {
  const report = reconcileReleaseReadiness(fixture);
  assert.equal(report.report_version, "phase-10-release-readiness-v1");
  assert.equal(report.summary.source_rows, 48);
  assert.equal(report.summary.checks, 15);
  assert.equal(report.summary.passed_checks, 15);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation rejects identifiers, ledger drift and foreign-tenant access", () => {
  const direct = structuredClone(fixture);
  direct.migration_waves[0].email = "forbidden@example.test";
  assert.throws(() => reconcileReleaseReadiness(direct), /Direct identifiers or raw credentials are forbidden/);

  const forged = structuredClone(fixture);
  forged.control_totals[7].target_value += 1;
  forged.evidence_runs[0].foreign_tenant_access_count = 1;
  const report = reconcileReleaseReadiness(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "release_control_total_drift"));
  assert.ok(report.review_items.some((item) => item.issue_type === "foreign_tenant_access_detected"));
});

test("reconciliation blocks self-approval and a forged production go decision", () => {
  const forged = structuredClone(fixture);
  forged.release_candidates[0].status = "approved";
  forged.release_candidates[0].approved_by_hash = forged.release_candidates[0].prepared_by_hash;
  forged.release_decisions[0].decision = "go";
  const report = reconcileReleaseReadiness(forged);
  assert.equal(report.summary.ready_for_production, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_release_candidate"));
  assert.ok(report.review_items.some((item) => item.issue_type === "release_actor_separation_failed"));
  assert.ok(report.review_items.some((item) => item.issue_type === "false_production_readiness_claim"));
});

test("acceptance, migration map and runbook preserve explicit production blockers and rollback triggers", () => {
  assert.match(acceptance, /must not be marked production complete/);
  assert.match(acceptance, /Source-complete evidence is never presented as executable production proof/);
  assert.match(migrationMap, /ready for sanitized rehearsal/);
  assert.match(migrationMap, /\*\*not ready for production\*\*/);
  for (const trigger of [
    "unauthorized foreign-tenant read or write",
    "debit/credit or immutable-ledger control-total drift",
    "critical authentication, authorization or payment-truth failure",
  ]) {
    assert.match(runbook, new RegExp(trigger));
  }
});
