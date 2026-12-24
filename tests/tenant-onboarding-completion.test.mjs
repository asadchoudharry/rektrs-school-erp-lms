import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileTenantOnboarding } from "../tools/data-reconciliation/reconcile_tenant_onboarding.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  provision,
  stepAction,
  importAction,
  importReview,
  requestActivation,
  approveActivation,
  reconciliationAction,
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
  read("apps/platform/database/migrations/2026_07_29_050000_complete_tenant_onboarding_provisioning.php"),
  read("apps/platform/app/Domain/ControlPlane/Actions/ProvisionTenant.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/RecordTenantOnboardingStep.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/CreateTenantImportPlan.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/ReviewTenantImportPlan.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/RequestTenantActivation.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/ApproveTenantActivation.php"),
  read("apps/platform/app/Domain/Onboarding/Actions/RecordTenantOnboardingReconciliation.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/TenantOnboardingController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/platform-onboarding-client.ts"),
  read("apps/mobile/lib/api/generated/platform_onboarding_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_2_TENANT_ONBOARDING_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_TENANT_ONBOARDING_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-tenant-onboarding-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("onboarding migration creates five forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_onboarding_runs",
    "tenant_onboarding_steps",
    "tenant_import_plans",
    "tenant_activation_requests",
    "tenant_onboarding_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("tenant provisioning is fail-closed in onboarding with four locked fresh setup steps", () => {
  assert.match(provision, /'status' => 'onboarding'/);
  assert.match(provision, /OnboardingSteps::FRESH_START/);
  assert.match(provision, /'completed_step_count' => 4/);
  assert.match(provision, /organization/);
  assert.match(provision, /region_locale/);
  assert.match(provision, /commercial_contract/);
  assert.match(provision, /owner_invitation_email_hash/);
  assert.doesNotMatch(provision, /'owner_email'\s*=>\s*\$input\['owner_email'\]/);
});

test("seven-step setup evidence is immutable and import-aware", () => {
  assert.match(stepAction, /OnboardingSteps::isRequired/);
  assert.match(stepAction, /Activated onboarding evidence cannot be rewritten/);
  assert.match(stepAction, /locked to different evidence/);
  assert.match(stepAction, /Import rehearsal requires a separately approved import plan/);
  assert.match(stepAction, /completed_step_count/);
});

test("import and activation use exact controls plus maker-checker separation", () => {
  assert.match(importAction, /source_row_count/);
  assert.match(importAction, /mapping_checksum/);
  assert.match(importReview, /request and approval require different actors/);
  assert.match(requestActivation, /OnboardingReadiness::assertReady/);
  assert.match(approveActivation, /Activation request and approval require different actors/);
  assert.match(approveActivation, /DB::table\('tenants'\).*'status' => 'active'/s);
  assert.match(reconciliationAction, /required_step_count.*completed_step_count/s);
});

test("Laravel, OpenAPI, TypeScript and Dart expose six onboarding completion operations", () => {
  const paths = [
    "/api/v1/platform/onboarding/tenants/{tenant}/steps",
    "/api/v1/platform/onboarding/tenants/{tenant}/import-plans",
    "/api/v1/platform/onboarding/import-plans/{importPlan}/review",
    "/api/v1/platform/onboarding/tenants/{tenant}/activation-requests",
    "/api/v1/platform/onboarding/activation-requests/{activationRequest}/approval",
    "/api/v1/platform/onboarding/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path));
  for (const route of ["onboarding/tenants/", "onboarding/import-plans/", "onboarding/activation-requests/", "onboarding/reconciliations"]) {
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const method of [
    "recordOnboardingStep",
    "createImportPlan",
    "reviewImportPlan",
    "requestTenantActivation",
    "approveTenantActivation",
    "recordOnboardingReconciliation",
  ]) {
    assert.match(controller + typescript + dart, new RegExp(method));
  }
  assert.match(routes, /prefix\('v1\/platform\/onboarding'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.onboarding\.approve/);
});

test("SaaS Admin directs setup actions to the authenticated platform console", () => {
  for (const label of [
    "Institution setup command center",
    "Seven-step activation contract",
    "Fresh database setup",
    "Maker-checker activation",
    "Setup reference — open the authenticated console",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /href="\/platform-admin"/);
  assert.doesNotMatch(workspace, /setOnboardingProgress|setActivationState|advanceActivation/);
  assert.match(delivery, /Tenant onboarding and provisioning completion/);
  assert.match(delivery, /Tenant onboarding and provisioning completion[\s\S]*state: "Source complete"/);
});

test("sanitized onboarding rehearsal passes 24 rows and 11 controls", () => {
  const report = reconcileTenantOnboarding(fixture);
  assert.equal(report.report_version, "phase-2-tenant-onboarding-v1");
  assert.equal(report.summary.source_rows, 24);
  assert.equal(report.summary.target_rows, 24);
  assert.equal(report.summary.checks, 11);
  assert.equal(report.summary.passed_checks, 11);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.completed_steps, 14);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation blocks direct identifiers, step gaps, money/data drift and self approval", () => {
  const forged = structuredClone(fixture);
  forged.tenants[0].email = "forbidden@example.test";
  forged.steps.pop();
  forged.import_plans[0].target_row_count += 1;
  forged.activation_requests[0].approved_by_hash = forged.activation_requests[0].requested_by_hash;
  const report = reconcileTenantOnboarding(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "direct_identifier_or_secret"));
  assert.ok(report.review_items.some((item) => item.issue_type === "onboarding_step_gap"));
  assert.ok(report.review_items.some((item) => item.issue_type === "import_control_drift"));
  assert.ok(report.review_items.some((item) => item.issue_type === "activation_governance_failed"));
});

test("acceptance and migration map keep runtime activation explicitly open", async () => {
  for (const file of [
    "docs/PHASE_2_TENANT_ONBOARDING_ACCEPTANCE.md",
    "docs/migration/PHASE_2_TENANT_ONBOARDING_MAP.md",
    "docs/migration/phase-2-tenant-onboarding-sample-rehearsal-report.json",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as a live production/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not ready for production\*\*/);
});

