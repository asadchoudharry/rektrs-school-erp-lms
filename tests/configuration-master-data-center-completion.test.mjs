import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileConfigurationCenter } from "../tools/data-reconciliation/reconcile_configuration_center.mjs";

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
  read("apps/platform/database/migrations/2026_07_30_050000_create_configuration_master_data_center.php"),
  read("apps/platform/app/Domain/Configuration/GovernedConfigurationOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/ConfigurationCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/configuration-center-client.ts"),
  read("apps/mobile/lib/api/generated/configuration_center_api.dart"),
  read("app/configuration-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/CONFIGURATION_MASTER_DATA_CENTER_ACCEPTANCE.md"),
  read("docs/migration/CONFIGURATION_MASTER_DATA_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/configuration-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Configuration Center migration creates ten forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_configuration_sets",
    "tenant_configuration_versions",
    "tenant_configuration_scope_overrides",
    "tenant_reference_catalogs",
    "tenant_reference_values",
    "tenant_number_sequences",
    "tenant_number_allocations",
    "tenant_configuration_drift_receipts",
    "tenant_configuration_reconciliations",
    "tenant_configuration_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:password|secret|api_key|access_token|refresh_token)'/);
});

test("configuration versions are schema-bound, impact-verified and maker-checker published", () => {
  assert.match(operations, /Configuration versions must advance monotonically without gaps/);
  assert.match(operations, /Configuration payloads may contain secret references, never secret material/);
  assert.match(operations, /Configuration impact preview requires exact staged evidence and zero blockers/);
  assert.match(operations, /Configuration approval requires impact-verified evidence and a different authorized actor/);
  assert.match(operations, /Publishing requires the exact approved checksum and server-observed publication time/);
  assert.match(provider, /platform\.configuration\.approve/);
  assert.match(provider, /configuration_worker/);
});

test("reference values, allocations and drift evidence preserve stable runtime boundaries", () => {
  assert.match(operations, /Published reference codes are immutable; stage a new effective version instead/);
  assert.match(operations, /Number sequence changed; refresh before allocating/);
  assert.match(operations, /Number-allocation replay belongs to a different aggregate/);
  assert.match(operations, /lockForUpdate/);
  assert.match(operations, /Configuration drift evidence must expire within 30 minutes/);
  assert.match(controller, /tenant.*institution.*campus.*academic_session.*role/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose ten Configuration Center operations", () => {
  const paths = [
    "/api/v1/platform/configuration/catalog",
    "/api/v1/platform/configuration/sets",
    "/api/v1/platform/configuration/sets/{set}/versions",
    "/api/v1/platform/configuration/versions/{version}/impact-previews",
    "/api/v1/platform/configuration/versions/{version}/approval",
    "/api/v1/platform/configuration/versions/{version}/publication",
    "/api/v1/platform/configuration/reference-catalogs/{catalog}/values",
    "/api/v1/platform/configuration/number-sequences/{sequence}/allocations",
    "/api/v1/platform/configuration/drift-receipts",
    "/api/v1/platform/configuration/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path
      .replace("{set}", "${setId}")
      .replace("{version}", "${versionId}")
      .replace("{catalog}", "${catalogId}")
      .replace("{sequence}", "${sequenceId}");
    const dartPath = path
      .replace("{set}", "$setId")
      .replace("{version}", "$versionId")
      .replace("{catalog}", "$catalogId")
      .replace("{sequence}", "$sequenceId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/configuration'\)/);
  assert.match(routes, /whereUuid\('set'\)/);
  assert.match(routes, /whereUuid\('version'\)/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Configuration Center covers promotion, master data, numbering, drift and reconciliation", () => {
  for (const label of [
    "One trusted source for every institutional rule",
    "Run impact preview",
    "Record separate approval",
    "Stage reference value",
    "Allocate next number",
    "Record repaired probe",
    "Run 18-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /ConfigurationCenterWorkspace/);
  assert.match(shell, /configuration-center/);
  assert.match(styles, /\.configuration-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 46 rows and 18 controls without claiming production", () => {
  const report = reconcileConfigurationCenter(fixture);
  assert.equal(report.report_version, "configuration-master-data-center-v1");
  assert.equal(report.summary.evidence_rows, 46);
  assert.equal(report.summary.checks, 18);
  assert.equal(report.summary.passed_checks, 18);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /46 evidence rows/);
  assert.match(acceptance, /18\/18/);
});

test("reconciliation rejects secrets, foreign tenants, self approval, code drift, number reuse and stale probes", () => {
  const forged = structuredClone(fixture);
  forged.metadata.api_key = "forbidden";
  forged.configuration_sets[0].tenant_id = "34000000-0000-7000-8000-000000000999";
  forged.configuration_versions[1].approved_by_hash = forged.configuration_versions[1].requested_by_hash;
  forged.configuration_versions[1].configuration_json.secret = "forbidden";
  forged.configuration_versions[3].version = 3;
  delete forged.reference_values[0].localized_labels.ar;
  forged.number_allocations[1].rendered_number = forged.number_allocations[2].rendered_number;
  forged.number_sequences[0].next_value = 1550;
  forged.drift_receipts[0].expires_at = "2026-07-30T13:00:00Z";
  forged.audit_receipts[0].aggregate_id = "34000000-0000-7000-8000-000000009999";
  forged.reconciliations[0].allocation_count = 99;

  const report = reconcileConfigurationCenter(forged);
  const issues = report.review_items.map((item) => item.issue_type);
  for (const issue of [
    "direct_identifier_or_secret",
    "cross_tenant_configuration_row",
    "configuration_self_approval",
    "secret_bearing_configuration",
    "configuration_version_gap",
    "reference_locale_drift",
    "reused_rendered_number",
    "sequence_allocation_drift",
    "invalid_drift_evidence",
    "orphan_configuration_audit_receipt",
    "configuration_control_drift",
  ]) assert.ok(issues.includes(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("acceptance evidence preserves real database, cache, migration and UAT gates", async () => {
  await access(new URL("docs/migration/phase-configuration-master-data-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as live configuration promotion/);
  assert.match(migrationMap, /Do not migrate raw passwords/);
  assert.match(migrationMap, /ready_for_production: false/);
  assert.match(phaseStatus, /Configuration\/Master Data/);
  assert.match(delivery, /Configuration, Master Data & Numbering Control Center/);
});
