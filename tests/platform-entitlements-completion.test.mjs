import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcilePlatformEntitlements } from "../tools/data-reconciliation/reconcile_platform_entitlements.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  stagePolicy,
  approvePolicy,
  requestOverride,
  approveOverride,
  usage,
  requestControl,
  approveControl,
  decisionEngine,
  reconcileAction,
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
  read("apps/platform/database/migrations/2026_07_29_060000_complete_platform_entitlement_governance.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/StageEntitlementPolicyVersion.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/ApproveEntitlementPolicyVersion.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/RequestTenantEntitlementOverride.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/ApproveTenantEntitlementOverride.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/RecordTenantUsageEvent.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/RequestTenantFeatureControl.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/ApproveTenantFeatureControl.php"),
  read("apps/platform/app/Domain/Entitlements/Support/EntitlementDecisionEngine.php"),
  read("apps/platform/app/Domain/Entitlements/Actions/RecordEntitlementReconciliation.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/PlatformEntitlementController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/platform-entitlements-client.ts"),
  read("apps/mobile/lib/api/generated/platform_entitlements_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_2_PLATFORM_ENTITLEMENTS_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_PLATFORM_ENTITLEMENTS_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-platform-entitlements-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("entitlement migration versions projections and forces tenant RLS", () => {
  for (const table of [
    "entitlement_policy_versions",
    "tenant_entitlement_override_requests",
    "tenant_usage_meter_events",
    "tenant_feature_control_requests",
    "tenant_entitlement_evaluation_receipts",
    "entitlement_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  for (const tenantTable of [
    "tenant_entitlement_override_requests",
    "tenant_usage_meter_events",
    "tenant_feature_control_requests",
    "tenant_entitlement_evaluation_receipts",
    "entitlement_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`'${tenantTable}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /ALTER TABLE feature_entitlements FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.match(migration, /expected_entitlement_version/);
});

test("plan capability policy versions are checksummed and maker-checker published", () => {
  assert.match(stagePolicy, /EntitlementEvidence::checksum/);
  assert.match(stagePolicy, /Policy key was replayed with different entitlement content/);
  assert.match(approvePolicy, /request and approval require different actors/);
  assert.match(approvePolicy, /status' => 'retired'/);
  assert.match(approvePolicy, /status' => 'published'/);
  assert.match(provider, /platform\.entitlements\.policies\.request/);
  assert.match(provider, /platform\.entitlements\.policies\.approve/);
});

test("tenant overrides are optimistic, expiring and separately approved", () => {
  assert.match(requestOverride, /expected_entitlement_version/);
  assert.match(requestOverride, /Entitlement version is stale/);
  assert.match(requestOverride, /tenantContext->tenantId/);
  assert.match(approveOverride, /request and approval require different actors/);
  assert.match(approveOverride, /Entitlement changed after the override request/);
  assert.match(approveOverride, /override_expires_at/);
  assert.match(approveOverride, /'version' => \(\(int\) \$entitlement->version\) \+ 1/);
});

test("usage metering derives limits on the server and resists replay", () => {
  assert.match(usage, /hash\('sha256', \$input\['event_key'\]\)/);
  assert.match(usage, /Usage event key was replayed with different evidence/);
  assert.match(usage, /Feature is not entitled/);
  assert.match(usage, /\$limits\[\$input\['meter_key'\]\]/);
  assert.match(usage, /limit_exceeded/);
  assert.doesNotMatch(controller, /limit_quantity.*validate/s);
});

test("rollouts and kill switches use dual control with disable precedence", () => {
  assert.match(requestControl, /kill switch must disable the feature with zero allocation/i);
  assert.match(approveControl, /request and approval require different actors/);
  assert.match(approveControl, /'status' => 'superseded'/);
  assert.match(decisionEngine, /kill_switch_active/);
  assert.match(decisionEngine, /rollout_included/);
  assert.match(decisionEngine, /rollout_excluded/);
  assert.match(decisionEngine, /quota_exceeded/);
  assert.match(decisionEngine, /subjectReferenceHash/);
  assert.match(decisionEngine, /tenant_entitlement_evaluation_receipts/);
  assert.match(decisionEngine, /addMinutes\(5\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|subject_reference)'/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eight matching operations", () => {
  const paths = [
    "/api/v1/platform/entitlements/plans/{plan}/policies",
    "/api/v1/platform/entitlements/policy-versions/{version}/approval",
    "/api/v1/platform/entitlements/tenants/{tenant}/overrides",
    "/api/v1/platform/entitlements/overrides/{override}/approval",
    "/api/v1/platform/entitlements/usage-events",
    "/api/v1/platform/entitlements/controls",
    "/api/v1/platform/entitlements/controls/{control}/approval",
    "/api/v1/platform/entitlements/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path));
  for (const route of [
    "entitlements/plans/",
    "entitlements/policy-versions/",
    "entitlements/tenants/",
    "entitlements/overrides/",
    "entitlements/usage-events",
    "entitlements/controls",
    "entitlements/reconciliations",
  ]) {
    const pattern = new RegExp(route.replaceAll("/", "\\/"));
    assert.match(typescript, pattern);
    assert.match(dart, pattern);
  }
  for (const method of [
    "stageEntitlementPolicy",
    "approveEntitlementPolicy",
    "requestTenantOverride",
    "approveTenantOverride",
    "recordUsageEvent",
    "requestFeatureControl",
    "approveFeatureControl",
    "recordEntitlementReconciliation",
  ]) {
    assert.match(controller + typescript + dart, new RegExp(method));
  }
  assert.match(routes, /prefix\('v1\/platform\/entitlements'\)/);
  assert.match(routes, /tenant\.context/);
});

test("SaaS Feature Control exposes every governed decision surface", () => {
  for (const label of [
    "Entitlement decision center",
    "Versioned plan capability policies",
    "Expiring tenant overrides",
    "Atomic quota meter",
    "Deterministic rollout cohorts",
    "Dual-control rollout & kill switch",
    "Explainable evaluations",
    "Source evidence only — runtime enforcement pending",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /setPolicyState/);
  assert.match(workspace, /setOverrideState/);
  assert.match(workspace, /setUsageQuantity/);
  assert.match(workspace, /setRolloutState/);
  assert.match(workspace, /setKillSwitchState/);
  assert.match(delivery, /Feature entitlement, quota and rollout completion/);
  assert.match(delivery, /Feature entitlement, quota and rollout completion[\s\S]*state: "Source complete"/);
});

test("sanitized entitlement rehearsal passes 30 rows and 13 controls", () => {
  const report = reconcilePlatformEntitlements(fixture);
  assert.equal(report.report_version, "phase-2-platform-entitlements-v1");
  assert.equal(report.summary.source_rows, 30);
  assert.equal(report.summary.target_rows, 30);
  assert.equal(report.summary.checks, 13);
  assert.equal(report.summary.passed_checks, 13);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.allowed_evaluations, 3);
  assert.equal(report.summary.denied_evaluations, 4);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation blocks identity leakage, quota drift, self approval and kill-switch bypass", () => {
  const forged = structuredClone(fixture);
  forged.entitlements[0].email = "forbidden@example.test";
  forged.usage_events[1].aggregate_quantity += 1;
  forged.overrides[0].approved_by_hash = forged.overrides[0].requested_by_hash;
  forged.evaluations.find((row) => row.reason_code === "kill_switch_active").allowed = true;
  const report = reconcilePlatformEntitlements(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "direct_identifier_or_secret"));
  assert.ok(report.review_items.some((item) => item.issue_type === "usage_meter_drift"));
  assert.ok(report.review_items.some((item) => item.issue_type === "override_governance_failed"));
  assert.ok(report.review_items.some((item) => item.issue_type === "kill_switch_precedence_failed"));
});

test("acceptance and migration map keep runtime enforcement explicitly open", async () => {
  for (const file of [
    "docs/PHASE_2_PLATFORM_ENTITLEMENTS_ACCEPTANCE.md",
    "docs/migration/PHASE_2_PLATFORM_ENTITLEMENTS_MAP.md",
    "docs/migration/phase-2-platform-entitlements-sample-rehearsal-report.json",
    "packages/api-contracts/generated/typescript/platform-entitlements-client.ts",
    "apps/mobile/lib/api/generated/platform_entitlements_api.dart",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as live production enforcement/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not\s+ready for production\*\*/);
  assert.match(reconcileAction, /ready_for_production|blocking_item_count|status/s);
});
