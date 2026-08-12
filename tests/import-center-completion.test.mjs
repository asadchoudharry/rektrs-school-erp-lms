import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileImportCenter } from "../tools/data-reconciliation/reconcile_import_center.mjs";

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
  delivery,
  tracker,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_000000_create_governed_import_center.php"),
  read("apps/platform/app/Domain/Imports/GovernedImportOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/ImportCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/import-center-client.ts"),
  read("apps/mobile/lib/api/generated/import_center_api.dart"),
  read("app/import-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_STATUS.md"),
  read("docs/SAFE_IMPORT_CENTER_ACCEPTANCE.md"),
  read("docs/migration/SAFE_IMPORT_CENTER_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-import-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Import Center migration creates eight forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_import_templates",
    "tenant_import_batches",
    "tenant_import_validation_runs",
    "tenant_import_batch_approvals",
    "tenant_import_chunks",
    "tenant_import_rollback_receipts",
    "tenant_import_reconciliation_runs",
    "tenant_import_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("templates and source files are versioned, signed and duplicate safe", () => {
  assert.match(operations, /Template version was replayed with a different schema signature/);
  assert.match(operations, /source_fingerprint/);
  assert.match(operations, /Duplicate source fingerprint has conflicting content or mapping/);
  assert.match(operations, /template->status !== 'staged'/);
  assert.match(operations, /requested_by_hash.*actorHash/s);
});

test("validation, batch approval and chunks fail closed", () => {
  assert.match(operations, /valid_row_count.*invalid_row_count/s);
  assert.match(operations, /blocking_item_count.*=== 0/s);
  assert.match(operations, /different approver/);
  assert.match(operations, /Expected the next monotonic chunk ordinal/);
  assert.match(operations, /source_row_count.*target_row_count.*rejected_row_count/s);
});

test("rollback and reconciliation preserve exact controls and dual authority", () => {
  assert.match(operations, /expected_record_count.*reverted_record_count/s);
  assert.match(operations, /executed_by_hash.*verified_by_hash/s);
  assert.match(operations, /relationship_checksum/);
  assert.match(operations, /money_control_checksum/);
  assert.match(operations, /rollback_checkpoint_checksum/);
  assert.match(operations, /'status' => 'completed'/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eight Import Center operations", () => {
  const paths = [
    "/api/v1/platform/imports/templates",
    "/api/v1/platform/imports/templates/{template}/approval",
    "/api/v1/platform/imports/batches",
    "/api/v1/platform/imports/batches/{batch}/validations",
    "/api/v1/platform/imports/batches/{batch}/approval",
    "/api/v1/platform/imports/batches/{batch}/chunks",
    "/api/v1/platform/imports/batches/{batch}/rollback",
    "/api/v1/platform/imports/batches/{batch}/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path));
  for (const operation of [
    "stageImportTemplate",
    "approveImportTemplate",
    "createImportBatch",
    "recordImportValidation",
    "approveImportBatch",
    "recordImportChunk",
    "recordImportRollback",
    "recordImportReconciliation",
  ]) {
    assert.match(controller + typescript + dart + openapi, new RegExp(operation));
  }
  assert.match(routes, /prefix\('v1\/platform\/imports'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.imports\.execute/);
  assert.match(provider, /platform_import_worker/);
});

test("Import Center UI exposes the complete interactive governed workflow", () => {
  for (const label of [
    "SAFE IMPORT & MIGRATION CONTROL CENTER",
    "Signed import templates",
    "Export the class & section template first",
    "Preflight validation",
    "Error workbook",
    "Checkpoint ledger",
    "Source-to-target controls",
    "Source evidence only — production import remains locked",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  for (const setter of [
    "setTemplateApproved",
    "setValidated",
    "setBatchState",
    "setReconciled",
    "setRollbackVerified",
  ]) assert.match(workspace, new RegExp(setter));
  assert.match(shell, /Import Center/);
  assert.match(shell, /ImportCenterWorkspace/);
});

test("sanitized import rehearsal passes 40 rows and 16 controls", () => {
  const report = reconcileImportCenter(fixture);
  assert.equal(report.report_version, "safe-import-center-v1");
  assert.equal(report.summary.source_rows, 40);
  assert.equal(report.summary.target_rows, 40);
  assert.equal(report.summary.checks, 16);
  assert.equal(report.summary.passed_checks, 16);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation rejects identifiers, duplicate files, blockers, self approval, chunk gaps and drift", () => {
  const forged = structuredClone(fixture);
  forged.templates[0].email = "forbidden@example.test";
  forged.batches[1].source_fingerprint = forged.batches[0].source_fingerprint;
  forged.validations[0].blocking_item_count = 1;
  forged.approvals[0].approved_by_hash = forged.approvals[0].requested_by_hash;
  forged.chunks[1].ordinal = 4;
  forged.reconciliations[0].target_row_count -= 1;
  const report = reconcileImportCenter(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  for (const issueType of [
    "direct_identifier_or_secret",
    "duplicate_source_fingerprint",
    "validation_blocker",
    "import_self_approval",
    "non_monotonic_chunk",
    "reconciliation_control_drift",
  ]) assert.ok(report.review_items.some((item) => item.issue_type === issueType));
});

test("delivery tracker records the Import Center without overstating runtime completion", () => {
  assert.match(delivery, /Safe Import & Migration Control Center/);
  assert.match(delivery, /40-row\/16-control/);
  assert.match(tracker, /Safe Import & Migration Control Center/);
  assert.match(tracker, /ready_for_production: false/);
});

test("acceptance evidence keeps approved-data and runtime execution open", async () => {
  for (const file of [
    "docs/SAFE_IMPORT_CENTER_ACCEPTANCE.md",
    "docs/migration/SAFE_IMPORT_CENTER_MAP.md",
    "docs/migration/phase-safe-import-center-sample-rehearsal-report.json",
  ]) await access(new URL(file, projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as a completed production import/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not ready for production\*\*/);
});
