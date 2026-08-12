import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileFamilyEngagementCenter } from "../tools/data-reconciliation/reconcile_family_engagement_center.mjs";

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
  read("apps/platform/database/migrations/2026_07_30_080000_create_family_engagement_center.php"),
  read("apps/platform/app/Domain/FamilyEngagement/GovernedFamilyEngagementOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/FamilyEngagement/FamilyEngagementCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/family-engagement-client.ts"),
  read("apps/mobile/lib/api/generated/family_engagement_api.dart"),
  read("app/family-engagement-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/FAMILY_ENGAGEMENT_CENTER_ACCEPTANCE.md"),
  read("docs/migration/FAMILY_ENGAGEMENT_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/family-engagement-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("family engagement migration creates twelve forced-RLS evidence tables", () => {
  for (const table of [
    "family_engagement_policy_versions",
    "family_engagement_guardian_authorities",
    "family_engagement_requests",
    "family_engagement_request_events",
    "family_engagement_appointments",
    "family_engagement_consent_campaigns",
    "family_engagement_consent_receipts",
    "family_engagement_complaints",
    "family_engagement_appeals",
    "family_engagement_resolution_receipts",
    "family_engagement_reconciliations",
    "family_engagement_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|cnic|passport|address|narrative|password|secret)'/);
});

test("family workflows enforce authority, monotonicity, actor separation and exact closure", () => {
  for (const invariant of [
    "Family-engagement policy versions must advance monotonically without gaps",
    "Family-engagement policy approval requires exact evidence and a different authorized actor",
    "Guardian authority must be active, child-scoped, purpose-scoped and unexpired",
    "Family-request events must be strictly monotonic",
    "Family appointments must be positive and no longer than 120 minutes",
    "Family appointment overlaps an active staff slot",
    "Consent campaign publication requires a different authorized approver",
    "Consent decision must bind the active published notice",
    "Complaint investigation requires an independent authorized actor",
    "Appeal requires a decided complaint, an independent reviewer and an open appeal window",
    "Resolution requires a terminal source and exact acknowledgement evidence",
    "Family-engagement reconciliation requires exact control totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /family_engagement\.authority/);
  assert.match(provider, /family_engagement\.appeal/);
  assert.match(provider, /hasTenantPermission\(\$permission\)/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose fourteen family-engagement operations", () => {
  const paths = [
    "/api/v1/family-engagement/catalog",
    "/api/v1/family-engagement/policies",
    "/api/v1/family-engagement/policies/{policy}/approval",
    "/api/v1/family-engagement/guardian-authorities",
    "/api/v1/family-engagement/requests",
    "/api/v1/family-engagement/requests/{familyRequest}/transitions",
    "/api/v1/family-engagement/appointments",
    "/api/v1/family-engagement/appointments/{appointment}/confirmation",
    "/api/v1/family-engagement/consent-campaigns",
    "/api/v1/family-engagement/consent-campaigns/{campaign}/receipts",
    "/api/v1/family-engagement/complaints",
    "/api/v1/family-engagement/complaints/{complaint}/appeals",
    "/api/v1/family-engagement/resolutions",
    "/api/v1/family-engagement/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path
      .replaceAll("{policy}", "${policyId}")
      .replaceAll("{familyRequest}", "${requestId}")
      .replaceAll("{appointment}", "${appointmentId}")
      .replaceAll("{campaign}", "${campaignId}")
      .replaceAll("{complaint}", "${complaintId}");
    const dartPath = path
      .replaceAll("{policy}", "$policyId")
      .replaceAll("{familyRequest}", "$requestId")
      .replaceAll("{appointment}", "$appointmentId")
      .replaceAll("{campaign}", "$campaignId")
      .replaceAll("{complaint}", "$complaintId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/family-engagement'\)/);
  assert.match(routes, /whereUuid\('familyRequest'\)/);
  assert.match(controller, /allowed_purposes/);
  assert.match(controller, /family_ack_status/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Family Engagement workspace covers service, consent, complaints and reconciliation", () => {
  for (const label of [
    "Make every family interaction accountable",
    "Advance family request",
    "Confirm appointment",
    "Record verified decision",
    "Record complaint decision",
    "Record independent appeal",
    "Run 20-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /StudentCareWorkspace/);
  assert.match(shell, /isFamilyEngagementSuite = active === "family-engagement"/);
  assert.match(styles, /\.family-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized family rehearsal passes 50 rows and 20 controls without claiming production", () => {
  const report = reconcileFamilyEngagementCenter(fixture);
  assert.equal(report.report_version, "family-engagement-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 50);
  assert.equal(report.summary.checks, 20);
  assert.equal(report.summary.passed_checks, 20);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /50-row fixture/);
  assert.match(acceptance, /20\/20/);
});

test("reconciliation rejects sensitive, foreign, stale, mismatched and self-reviewed family evidence", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.guardian_authorities[0].tenant_id = "41000000-0000-7000-8000-000000000999";
  forged.policy_versions[1].approved_by_hash = forged.policy_versions[1].requested_by_hash;
  forged.guardian_authorities[1].expires_at = "2026-07-01T00:00:00Z";
  forged.requests[0].authority_id = forged.guardian_authorities[1].id;
  forged.requests[1].sla_due_at = "2026-08-30T00:00:00Z";
  forged.request_events[1].sequence = 4;
  forged.appointments[1].starts_at = forged.appointments[0].starts_at;
  forged.appointments[1].ends_at = forged.appointments[0].ends_at;
  forged.consent_campaigns[0].approved_by_hash = forged.consent_campaigns[0].requested_by_hash;
  forged.consent_receipts[0].notice_checksum = "ffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffffff";
  forged.complaints[0].investigator_hash = forged.complaints[0].submitted_by_hash;
  forged.appeals[0].reviewed_by_hash = forged.complaints[0].investigator_hash;
  forged.resolution_receipts[0].ack_checksum = null;
  forged.audit_receipts[0].aggregate_id = "41000000-0000-7000-8000-000000009999";
  forged.reconciliations[0].control_count = 19;

  const report = reconcileFamilyEngagementCenter(forged);
  const issueTypes = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_family_narrative",
    "cross_tenant_family_row",
    "family_policy_self_approval",
    "invalid_guardian_authority_state",
    "family_request_authority_mismatch",
    "family_request_sla_drift",
    "invalid_family_request_event_sequence",
    "family_appointment_collision",
    "invalid_family_consent_campaign",
    "invalid_family_consent_receipt",
    "invalid_independent_complaint_review",
    "invalid_independent_family_appeal",
    "invalid_family_resolution_receipt",
    "orphan_family_audit_receipt",
    "family_engagement_control_total_drift",
  ]) assert.ok(issueTypes.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("specified communication and legacy front-office evidence map to governed family engagement", () => {
  assert.match(parity, /SPEC-11.*Family Engagement, Requests, Consent & Resolution Center.*source applied/);
  assert.match(migrationMap, /Do not infer consent from notice delivery/);
  assert.match(migrationMap, /ready_for_production: true/);
});

test("acceptance preserves identity, channel, policy, RLS and role-UAT gates", async () => {
  await access(new URL("docs/migration/phase-family-engagement-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /real guardian has been verified/);
  assert.match(phaseStatus, /50-row\/20-control family reconciliation/);
  assert.match(delivery, /Family Engagement, Requests, Consent & Resolution Control Center/);
});
