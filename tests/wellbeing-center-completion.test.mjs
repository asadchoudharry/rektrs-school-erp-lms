import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileWellbeingCenter } from "../tools/data-reconciliation/reconcile_wellbeing_center.mjs";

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
  parity,
  delivery,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_070000_create_student_wellbeing_center.php"),
  read("apps/platform/app/Domain/Wellbeing/GovernedWellbeingOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Wellbeing/WellbeingCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/wellbeing-center-client.ts"),
  read("apps/mobile/lib/api/generated/wellbeing_center_api.dart"),
  read("app/wellbeing-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/STUDENT_WELLBEING_CENTER_ACCEPTANCE.md"),
  read("docs/migration/STUDENT_WELLBEING_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/wellbeing-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("wellbeing migration creates twelve forced-RLS evidence tables", () => {
  for (const table of [
    "wellbeing_policy_versions",
    "wellbeing_medical_profiles",
    "wellbeing_consent_receipts",
    "wellbeing_clinic_encounters",
    "wellbeing_safeguarding_cases",
    "wellbeing_safeguarding_events",
    "wellbeing_behaviour_incidents",
    "wellbeing_intervention_plans",
    "wellbeing_intervention_reviews",
    "wellbeing_disclosure_receipts",
    "wellbeing_reconciliations",
    "wellbeing_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|cnic|passport|diagnosis|narrative|password|secret)'/);
});

test("wellbeing workflows preserve consent, actor separation, monotonic events and bounded disclosure", () => {
  for (const invariant of [
    "Wellbeing policy versions must advance monotonically without gaps",
    "Wellbeing policy approval requires exact evidence and a different authorized actor",
    "Clinic encounters require active consent or a checksum-bound emergency override",
    "Safeguarding events must be strictly monotonic",
    "Safeguarding closure requires a separate authorized actor",
    "Behaviour review requires a different authorized actor",
    "Intervention approval requires unexpired evidence and a different authorized actor",
    "Intervention reviews must be strictly monotonic",
    "Disclosure receipts must be purpose-limited and expire within 24 hours",
    "Wellbeing reconciliation requires exact control totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /wellbeing\.clinical/);
  assert.match(provider, /wellbeing\.safeguarding/);
  assert.match(provider, /wellbeing\.disclose/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose fourteen wellbeing operations", () => {
  const paths = [
    "/api/v1/wellbeing/catalog",
    "/api/v1/wellbeing/policies",
    "/api/v1/wellbeing/policies/{policy}/approval",
    "/api/v1/wellbeing/medical-profiles",
    "/api/v1/wellbeing/consent-receipts",
    "/api/v1/wellbeing/clinic-encounters",
    "/api/v1/wellbeing/safeguarding-cases",
    "/api/v1/wellbeing/safeguarding-cases/{case}/transitions",
    "/api/v1/wellbeing/behaviour-incidents",
    "/api/v1/wellbeing/intervention-plans",
    "/api/v1/wellbeing/intervention-plans/{plan}/approval",
    "/api/v1/wellbeing/intervention-plans/{plan}/reviews",
    "/api/v1/wellbeing/disclosure-receipts",
    "/api/v1/wellbeing/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path
      .replaceAll("{policy}", "${policyId}")
      .replaceAll("{case}", "${caseId}")
      .replaceAll("{plan}", "${planId}");
    const dartPath = path
      .replaceAll("{policy}", "$policyId")
      .replaceAll("{case}", "$caseId")
      .replaceAll("{plan}", "$planId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/wellbeing'\)/);
  assert.match(routes, /whereUuid\('policy'\)/);
  assert.match(routes, /whereUuid\('case'\)/);
  assert.match(routes, /whereUuid\('plan'\)/);
  assert.match(controller, /emergency_protocol_checksum/);
  assert.match(controller, /guardian_ack_status/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Student Care workspace covers clinic, safeguarding, behaviour, intervention and reconciliation", () => {
  for (const label of [
    "Protect every learner without overexposing their story",
    "Record clinic receipt",
    "Advance safeguarded case",
    "Record review decision",
    "Approve intervention",
    "Record plan review",
    "Run 19-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /StudentCareWorkspace/);
  assert.match(shell, /isWellbeingSuite = active === "care"/);
  assert.match(styles, /\.wellbeing-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 44 rows and 19 controls without claiming production", () => {
  const report = reconcileWellbeingCenter(fixture);
  assert.equal(report.report_version, "student-wellbeing-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 44);
  assert.equal(report.summary.checks, 19);
  assert.equal(report.summary.passed_checks, 19);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /44-row fixture/);
  assert.match(acceptance, /19\/19/);
});

test("reconciliation rejects sensitive content, foreign tenants, missing consent, unsafe case and reviewer decisions", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.medical_profiles[0].tenant_id = "36000000-0000-7000-8000-000000000999";
  forged.policy_versions[1].approved_by_hash = forged.policy_versions[1].requested_by_hash;
  forged.consent_receipts[0].status = "revoked";
  forged.consent_receipts[0].revoked_at = null;
  forged.clinic_encounters[0].emergency_override = false;
  forged.safeguarding_cases[0].retention_hold = false;
  forged.safeguarding_events[1].sequence = 4;
  forged.safeguarding_cases[0].approved_closure_by_hash = forged.safeguarding_cases[0].opened_by_hash;
  forged.behaviour_incidents[1].reviewed_by_hash = forged.behaviour_incidents[1].reported_by_hash;
  forged.behaviour_incidents[2].points_delta = -101;
  forged.intervention_plans[0].source_id = "36000000-0000-7000-8000-000000009999";
  forged.intervention_plans[1].approved_by_hash = forged.intervention_plans[1].requested_by_hash;
  forged.intervention_reviews[0].sequence = 2;
  forged.disclosure_receipts[0].expires_at = "2026-08-02T00:00:00Z";
  forged.audit_receipts[0].aggregate_id = "36000000-0000-7000-8000-000000009999";
  forged.reconciliations[0].control_count = 18;

  const report = reconcileWellbeingCenter(forged);
  const issueTypes = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_sensitive_narrative",
    "cross_tenant_wellbeing_row",
    "wellbeing_policy_self_approval",
    "invalid_wellbeing_consent_state",
    "clinic_consent_or_emergency_evidence_missing",
    "safeguarding_retention_hold_missing",
    "invalid_safeguarding_event_sequence",
    "safeguarding_self_closure",
    "behaviour_review_separation_failed",
    "invalid_behaviour_points",
    "orphan_intervention_source",
    "invalid_intervention_approval",
    "intervention_review_sequence_gap",
    "invalid_wellbeing_disclosure",
    "orphan_wellbeing_audit_receipt",
    "wellbeing_control_total_drift",
  ]) assert.ok(issueTypes.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("legacy Behaviour Records and specified health/safeguarding capability map to the governed center", () => {
  assert.match(parity, /LEG-ADDON-BEHAVIOUR_RECORDS.*Student Wellbeing, Safeguarding & Behaviour Center.*source applied/);
  assert.match(parity, /SPEC-17.*source applied/);
  assert.match(migrationMap, /Do not copy diagnosis or narrative fields/);
  assert.match(migrationMap, /ready_for_production: true/);
});

test("acceptance evidence preserves clinical, safeguarding, data, RLS and role-UAT gates", async () => {
  await access(new URL("docs/migration/phase-student-wellbeing-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as medical advice/);
  assert.match(phaseStatus, /Student Wellbeing, Safeguarding & Behaviour Center/);
  assert.match(delivery, /Student Wellbeing, Safeguarding & Behaviour Control Center/);
});
