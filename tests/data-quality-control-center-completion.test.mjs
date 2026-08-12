import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileDataQualityCenter } from "../tools/data-reconciliation/reconcile_data_quality_center.mjs";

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
  phaseStatus,
  delivery,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_060000_create_data_quality_control_center.php"),
  read("apps/platform/app/Domain/DataQuality/GovernedDataQualityOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/DataQualityCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/data-quality-center-client.ts"),
  read("apps/mobile/lib/api/generated/data_quality_center_api.dart"),
  read("app/data-quality-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/DATA_QUALITY_CONTROL_CENTER_ACCEPTANCE.md"),
  read("docs/migration/DATA_QUALITY_CONTROL_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/data-quality-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Data Quality Center migration creates ten forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_data_quality_contracts",
    "tenant_data_quality_rules",
    "tenant_data_quality_runs",
    "tenant_data_quality_rule_results",
    "tenant_data_quality_exceptions",
    "tenant_duplicate_clusters",
    "tenant_data_remediation_plans",
    "tenant_data_remediation_actions",
    "tenant_data_quality_reconciliations",
    "tenant_data_quality_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|cnic|passport|password|secret|api_key|access_token)'/);
});

test("data contracts, profiling and remediation remain version-safe and maker-checker", () => {
  assert.match(operations, /Data-contract versions must advance monotonically without gaps/);
  assert.match(operations, /Data-contract approval requires exact checksums and a different authorized actor/);
  assert.match(operations, /Profiling requires complete active-rule coverage for the published contract/);
  assert.match(operations, /Rule-result totals must balance and remain within the profiled snapshot/);
  assert.match(operations, /Duplicate resolution requires reviewed evidence, a separate approver and an in-cluster survivor/);
  assert.match(operations, /Remediation approval requires unexpired preview, rollback evidence and a separate actor/);
  assert.match(operations, /Remediation actions must be bounded and strictly monotonic/);
  assert.match(provider, /platform\.data_quality\.approve/);
  assert.match(provider, /data_quality_worker/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose twelve Data Quality Center operations", () => {
  const paths = [
    "/api/v1/platform/data-quality/catalog",
    "/api/v1/platform/data-quality/contracts",
    "/api/v1/platform/data-quality/contracts/{contract}/approval",
    "/api/v1/platform/data-quality/contracts/{contract}/rules",
    "/api/v1/platform/data-quality/runs",
    "/api/v1/platform/data-quality/runs/{run}/results",
    "/api/v1/platform/data-quality/exceptions/{exception}/triage",
    "/api/v1/platform/data-quality/duplicate-clusters/{cluster}/decision",
    "/api/v1/platform/data-quality/remediation-plans",
    "/api/v1/platform/data-quality/remediation-plans/{plan}/approval",
    "/api/v1/platform/data-quality/remediation-plans/{plan}/actions",
    "/api/v1/platform/data-quality/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path
      .replaceAll("{contract}", "${contractId}")
      .replace("{run}", "${runId}")
      .replace("{exception}", "${exceptionId}")
      .replace("{cluster}", "${clusterId}")
      .replaceAll("{plan}", "${planId}");
    const dartPath = path
      .replaceAll("{contract}", "$contractId")
      .replace("{run}", "$runId")
      .replace("{exception}", "$exceptionId")
      .replace("{cluster}", "$clusterId")
      .replaceAll("{plan}", "$planId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/data-quality'\)/);
  assert.match(routes, /whereUuid\('contract'\)/);
  assert.match(routes, /whereUuid\('run'\)/);
  assert.match(routes, /whereUuid\('exception'\)/);
  assert.match(routes, /whereUuid\('cluster'\)/);
  assert.match(routes, /whereUuid\('plan'\)/);
  assert.match(controller, /domain_code/);
  assert.match(controller, /dataset_code/);
  assert.match(controller, /disposition_code/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Data Quality Center covers contracts, profiling, exceptions, duplicates, remediation and reconciliation", () => {
  for (const label of [
    "Trust every row before it drives a school decision",
    "Run governed profile",
    "Publish contract",
    "Assign exception",
    "Record merge decision",
    "Approve remediation",
    "Execute bounded chunk",
    "Run 20-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /DataQualityCenterWorkspace/);
  assert.match(shell, /data-quality-center/);
  assert.match(styles, /\.data-quality-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 48 rows and 20 controls without claiming production", () => {
  const report = reconcileDataQualityCenter(fixture);
  assert.equal(report.report_version, "data-quality-reconciliation-center-v1");
  assert.equal(report.summary.evidence_rows, 48);
  assert.equal(report.summary.checks, 20);
  assert.equal(report.summary.passed_checks, 20);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /48 evidence rows/);
  assert.match(acceptance, /20\/20/);
});

test("reconciliation rejects secrets, foreign tenants, self approval, orphan rules, imbalanced results and unsafe correction", () => {
  const forged = structuredClone(fixture);
  forged.metadata.api_key = "forbidden";
  forged.contracts[0].tenant_id = "35000000-0000-7000-8000-000000000999";
  forged.contracts[0].approved_by_hash = forged.contracts[0].requested_by_hash;
  forged.contracts[1].version = 3;
  forged.rules[0].contract_id = "35000000-0000-7000-8000-000000009999";
  forged.runs[0].expected_rule_count = 2;
  forged.rule_results[1].passed_row_count = 2200;
  forged.exceptions[0].rule_result_id = "35000000-0000-7000-8000-000000009999";
  forged.exceptions[2].resolved_at = null;
  forged.duplicate_clusters[0].survivor_reference_hash = "ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff";
  forged.duplicate_clusters[1].approved_by_hash = forged.duplicate_clusters[1].requested_by_hash;
  forged.remediation_plans[0].approved_by_hash = forged.remediation_plans[0].requested_by_hash;
  forged.remediation_actions[1].sequence = 4;
  forged.audit_receipts[0].aggregate_id = "35000000-0000-7000-8000-000000009999";
  forged.reconciliations[0].rule_count = 99;

  const report = reconcileDataQualityCenter(forged);
  const issues = report.review_items.map((item) => item.issue_type);
  for (const issue of [
    "direct_identifier_or_secret",
    "cross_tenant_data_quality_row",
    "data_contract_self_approval",
    "data_contract_version_gap",
    "orphan_data_quality_rule",
    "incomplete_rule_coverage",
    "unbalanced_rule_result",
    "orphan_data_quality_exception",
    "invalid_exception_disposition",
    "invalid_duplicate_survivor",
    "duplicate_self_approval",
    "invalid_remediation_approval",
    "remediation_sequence_gap",
    "orphan_data_quality_audit_receipt",
    "data_quality_control_drift",
  ]) assert.ok(issues.includes(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("acceptance evidence preserves database, production-data, worker and owner gates", async () => {
  await access(new URL("docs/migration/phase-data-quality-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as production data cleansing/);
  assert.match(migrationMap, /Do not migrate raw passwords/);
  assert.match(migrationMap, /ready_for_production: true/);
  assert.match(phaseStatus, /Data Quality Center/);
  assert.match(delivery, /Data Quality, Reconciliation & Exception Control Center/);
});
