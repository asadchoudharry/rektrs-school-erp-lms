import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileTenantDataLifecycle } from "../tools/data-reconciliation/reconcile_tenant_data_lifecycle.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  stagePolicy,
  approvePolicy,
  placeHold,
  releaseHold,
  subjectRequest,
  requestExport,
  approveExport,
  requestOffboarding,
  approveOffboarding,
  destruction,
  reconcileAction,
  policyCatalog,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  delivery,
  phaseStatus,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_29_080000_complete_tenant_data_lifecycle.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/StageTenantRetentionPolicy.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/ApproveTenantRetentionPolicy.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/PlaceTenantLegalHold.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/ReleaseTenantLegalHold.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/SubmitTenantDataSubjectRequest.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/RequestTenantDataExport.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/ApproveTenantDataExport.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/RequestTenantOffboarding.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/ApproveTenantOffboarding.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/RecordTenantDestructionReceipt.php"),
  read("apps/platform/app/Domain/DataLifecycle/Actions/RecordTenantDataLifecycleReconciliation.php"),
  read("apps/platform/app/Domain/DataLifecycle/Support/DataLifecyclePolicyCatalog.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/DataLifecycleController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/data-lifecycle-client.ts"),
  read("apps/mobile/lib/api/generated/data_lifecycle_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_STATUS.md"),
  read("docs/PHASE_2_TENANT_DATA_LIFECYCLE_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_TENANT_DATA_LIFECYCLE_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-tenant-data-lifecycle-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("data-lifecycle migration forces tenant RLS across every lifecycle table", () => {
  for (const table of [
    "tenant_data_retention_policies",
    "tenant_legal_holds",
    "tenant_data_subject_requests",
    "tenant_data_export_jobs",
    "tenant_offboarding_requests",
    "tenant_destruction_receipts",
    "tenant_data_lifecycle_audit_receipts",
    "tenant_data_lifecycle_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|raw_payload|access_token|ip_address)'/);
});

test("retention and residency policy is versioned, bounded and maker-checker", () => {
  assert.match(policyCatalog, /DATA_REGIONS/);
  assert.match(policyCatalog, /RETENTION_MIN_DAYS = 1/);
  assert.match(policyCatalog, /RETENTION_MAX_DAYS = 3650/);
  assert.match(stagePolicy, /expected_version/);
  assert.match(stagePolicy, /pending_approval/);
  assert.match(stagePolicy, /policy_checksum/);
  assert.match(approvePolicy, /request and approval require different actors/);
  assert.match(approvePolicy, /superseded/);
  assert.match(approvePolicy, /'status' => 'active'/);
});

test("legal holds preserve hashed scope and block silent self release", () => {
  assert.match(placeHold, /recordReferenceHash/);
  assert.match(placeHold, /holdKeyHash/);
  assert.match(placeHold, /'status' => 'active'/);
  assert.match(releaseHold, /placement and release require different actors/);
  assert.match(releaseHold, /release_evidence_checksum/);
  assert.doesNotMatch(placeHold + releaseHold, /email|phone|raw_payload|record_reference'\s*=>/);
});

test("privacy requests and exports are pseudonymous, purpose-limited and expiring", () => {
  assert.match(subjectRequest, /subjectHash/);
  assert.match(subjectRequest, /identity_verified/);
  assert.match(requestExport, /assertDatasetScopes/);
  assert.match(requestExport, /EXPORT_MAX_HOURS/);
  assert.match(requestExport, /verified same-tenant data-subject request/);
  assert.match(requestExport, /pending_approval/);
  assert.match(approveExport, /approved_for_generation/);
  assert.match(approveExport, /request and approval require different actors/);
  assert.doesNotMatch(approveExport, /'status' => 'available'/);
});

test("offboarding remains reversible and fails closed on legal holds", () => {
  assert.match(requestOffboarding, /activeHoldCount/);
  assert.match(requestOffboarding, /blocked_by_hold/);
  assert.match(requestOffboarding, /rollback_plan_checksum/);
  assert.match(requestOffboarding, /key_destruction_plan_checksum/);
  assert.match(approveOffboarding, /activeHoldCount > 0/);
  assert.match(approveOffboarding, /separately approved final export is required/);
  assert.match(approveOffboarding, /approved_for_suspension/);
  assert.doesNotMatch(approveOffboarding, /terminated|deleted|destroyed/);
});

test("destruction requires runtime transition, provider evidence and dual control", () => {
  assert.match(destruction, /destruction_in_progress/);
  assert.match(destruction, /execution and verification require different actors/);
  assert.match(destruction, /provider_attestation_checksum/);
  assert.match(destruction, /expected_key_count.*destroyed_key_count/s);
  assert.match(destruction, /expected_object_count.*destroyed_object_count/s);
  assert.match(destruction, /expected_record_count.*destroyed_record_count/s);
  assert.match(reconcileAction, /blocking_item_count/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eleven matching operations", () => {
  const paths = [
    "/api/v1/platform/data-lifecycle/retention-policies",
    "/api/v1/platform/data-lifecycle/retention-policies/{policy}/approval",
    "/api/v1/platform/data-lifecycle/legal-holds",
    "/api/v1/platform/data-lifecycle/legal-holds/{hold}/release",
    "/api/v1/platform/data-lifecycle/subject-requests",
    "/api/v1/platform/data-lifecycle/exports",
    "/api/v1/platform/data-lifecycle/exports/{export}/approval",
    "/api/v1/platform/data-lifecycle/offboarding-requests",
    "/api/v1/platform/data-lifecycle/offboarding-requests/{offboardingRequest}/approval",
    "/api/v1/platform/data-lifecycle/destruction-receipts",
    "/api/v1/platform/data-lifecycle/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path), path);
  for (const route of [
    "platform/data-lifecycle/retention-policies",
    "platform/data-lifecycle/legal-holds",
    "platform/data-lifecycle/subject-requests",
    "platform/data-lifecycle/exports",
    "platform/data-lifecycle/offboarding-requests",
    "platform/data-lifecycle/destruction-receipts",
    "platform/data-lifecycle/reconciliations",
  ]) {
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const method of [
    "stageRetentionPolicy",
    "approveRetentionPolicy",
    "placeLegalHold",
    "releaseLegalHold",
    "submitDataSubjectRequest",
    "requestDataExport",
    "approveDataExport",
    "requestTenantOffboarding",
    "approveTenantOffboarding",
    "recordDestructionReceipt",
    "recordDataLifecycleReconciliation",
  ]) {
    assert.match(typescript + dart, new RegExp(method));
  }
  assert.match(routes, /prefix\('v1\/platform\/data-lifecycle'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.data_lifecycle\.manage/);
  assert.match(provider, /platform\.data_lifecycle\.destruction\.verify/);
  assert.match(controller, /DataLifecyclePolicyCatalog/);
});

test("Data Lifecycle workspace exposes every governed control surface", () => {
  for (const label of [
    "Data lifecycle & privacy operations",
    "Retention & residency policy",
    "Legal-hold register",
    "Privacy-rights request",
    "Purpose-limited exports",
    "Reversible tenant offboarding",
    "Cryptographic destruction evidence",
    "Lifecycle reconciliation",
    "Source evidence only — runtime deletion remains locked",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /setRetentionState/);
  assert.match(workspace, /setHoldState/);
  assert.match(workspace, /setRequestState/);
  assert.match(workspace, /setOffboardingState/);
  assert.match(workspace, /setDestructionState/);
  assert.match(workspace, /setReconciliationState/);
  assert.match(workspace, /tab === "lifecycle"/);
  assert.match(workspace, /SecurityView onStage=\{setStagedAction\}/);
  assert.match(delivery, /Tenant data lifecycle and privacy operations/);
  assert.match(delivery, /Tenant data lifecycle and privacy operations[\s\S]*state: "Source complete"/);
  assert.match(phaseStatus, /32-row\/16-control lifecycle reconciliation/);
});

test("sanitized lifecycle rehearsal passes 32 rows and 16 controls", () => {
  const report = reconcileTenantDataLifecycle(fixture);
  assert.equal(report.report_version, "phase-2-tenant-data-lifecycle-v1");
  assert.equal(report.summary.source_rows, 32);
  assert.equal(report.summary.target_rows, 32);
  assert.equal(report.summary.checks, 16);
  assert.equal(report.summary.passed_checks, 16);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.active_legal_holds, 1);
  assert.equal(report.summary.approved_exports, 3);
  assert.equal(report.summary.verified_destruction_receipts, 2);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation rejects privacy leaks, unsafe regions, self approval and deletion drift", () => {
  const forged = structuredClone(fixture);
  forged.subject_requests[0].email = "forbidden@example.test";
  forged.retention_policies[0].data_region = "unknown";
  forged.retention_policies[1].approved_by_hash = forged.retention_policies[1].requested_by_hash;
  forged.legal_holds[0].released_by_hash = forged.legal_holds[0].placed_by_hash;
  forged.export_jobs[0].dataset_scopes = ["everything"];
  forged.offboarding_requests[0].status = "approved_for_suspension";
  forged.destruction_receipts[0].destroyed_object_count -= 1;
  forged.audit_receipts[0].aggregate_id = "missing-aggregate";
  const report = reconcileTenantDataLifecycle(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  for (const issue of [
    "direct_identifier_or_secret",
    "unsupported_data_region",
    "retention_policy_self_approval",
    "invalid_legal_hold",
    "unsafe_data_export",
    "offboarding_ignored_legal_hold",
    "destruction_verification_failed",
    "orphan_audit_receipt",
  ]) {
    assert.ok(report.review_items.some((item) => item.issue_type === issue), issue);
  }
});

test("acceptance and migration map keep live deletion explicitly locked", async () => {
  for (const file of [
    "docs/PHASE_2_TENANT_DATA_LIFECYCLE_ACCEPTANCE.md",
    "docs/migration/PHASE_2_TENANT_DATA_LIFECYCLE_MAP.md",
    "docs/migration/phase-2-tenant-data-lifecycle-sample-rehearsal-report.json",
    "packages/api-contracts/generated/typescript/data-lifecycle-client.ts",
    "apps/mobile/lib/api/generated/data_lifecycle_api.dart",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as live export, suspension, termination or deletion/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not\s+ready for production\*\*/);
});
