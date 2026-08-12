import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcilePlatformSecurity } from "../tools/data-reconciliation/reconcile_platform_security.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  stagePolicy,
  approvePolicy,
  registerRights,
  decideRights,
  requestRotation,
  approveRotation,
  vendorAssessment,
  openFinding,
  transitionFinding,
  attestation,
  reconcileAction,
  evidence,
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
  read("apps/platform/database/migrations/2026_07_29_080000_complete_platform_security_privacy_compliance.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/StageSecurityPolicyVersion.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/ApproveSecurityPolicyVersion.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/RegisterPrivacyRightsRequest.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/DecidePrivacyRightsRequest.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/RequestEncryptionKeyRotation.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/ApproveEncryptionKeyRotation.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/RecordVendorSecurityAssessment.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/OpenSecurityFinding.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/TransitionSecurityFinding.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/RecordComplianceAttestation.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Actions/RecordPlatformSecurityReconciliation.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Support/SecurityEvidence.php"),
  read("apps/platform/app/Domain/PlatformSecurity/Support/SecurityPolicyCatalog.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/PlatformSecurityController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/platform-security-client.ts"),
  read("apps/mobile/lib/api/generated/platform_security_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_STATUS.md"),
  read("docs/PHASE_2_PLATFORM_SECURITY_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_PLATFORM_SECURITY_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-platform-security-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("security migration forces tenant RLS across nine minimized evidence tables", () => {
  for (const table of [
    "security_policy_versions",
    "privacy_rights_requests",
    "security_key_rotation_requests",
    "vendor_security_assessments",
    "security_findings",
    "security_finding_events",
    "compliance_attestations",
    "security_audit_receipts",
    "security_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|name|raw_payload|access_token|secret|key_material)'/);
});

test("security policy versions are monotonic, checksummed and maker-checker", () => {
  assert.match(stagePolicy, /requestChecksum/);
  assert.match(stagePolicy, /latestVersion \+ 1/);
  assert.match(stagePolicy, /monotonic without gaps/);
  assert.match(stagePolicy, /classification_catalog_checksum/);
  assert.match(stagePolicy, /minor_safety_checksum/);
  assert.match(approvePolicy, /request and approval require different actors/);
  assert.match(approvePolicy, /'status' => 'approved'/);
});

test("privacy rights retain pseudonymous subjects and server-derived jurisdiction clocks", () => {
  assert.match(registerRights, /subjectReferenceHash/);
  assert.match(registerRights, /DUE_DAYS/);
  assert.match(registerRights, /addDays/);
  assert.match(registerRights, /pending_review/);
  assert.doesNotMatch(registerRights, /\['email'\]|\['phone'\]|\['name'\]/);
  assert.match(decideRights, /request and decision require different actors/);
  assert.match(decideRights, /approve.*approved.*rejected/s);
});

test("key rotation is hashed, expiring, rollback protected and never source-executed", () => {
  assert.match(policyCatalog, /KEY_SCOPES/);
  assert.match(requestRotation, /key_reference_hash/);
  assert.match(requestRotation, /dry_run_checksum/);
  assert.match(requestRotation, /rollback_plan_checksum/);
  assert.match(requestRotation, /Target key version must differ/);
  assert.match(approveRotation, /request and approval require different actors/);
  assert.match(approveRotation, /approved_for_execution/);
  assert.doesNotMatch(requestRotation + approveRotation, /'status' => 'executed'/);
});

test("vendor risk is server-derived and critical vendors fail closed", () => {
  assert.match(vendorAssessment, /critical.*critical/s);
  assert.match(vendorAssessment, /high.*high/s);
  assert.match(vendorAssessment, /critical.*blocked/s);
  assert.match(vendorAssessment, /approved_with_conditions/);
  assert.match(vendorAssessment, /vendor_reference_hash/);
  assert.match(vendorAssessment, /subprocessor_checksum/);
});

test("security findings follow a strict lifecycle with independent high-impact resolution", () => {
  assert.match(openFinding, /'status' => 'open'/);
  assert.match(openFinding, /'from_status' => 'detected'/);
  assert.match(policyCatalog, /open.*triaged/s);
  assert.match(policyCatalog, /triaged.*mitigated.*risk_accepted/s);
  assert.match(transitionFinding, /assertFindingTransition/);
  assert.match(transitionFinding, /Resolved findings require immutable resolution evidence/);
  assert.match(transitionFinding, /ownership and resolution verification require different actors/);
});

test("attestations and reconciliation preserve exact control and row totals", () => {
  assert.match(attestation, /Passed control count cannot exceed total controls/);
  assert.match(attestation, /passed_control_count.*control_count/s);
  assert.match(attestation, /attested.*conditional/s);
  assert.match(reconcileAction, /componentTotal/);
  assert.match(reconcileAction, /source_row_count.*target_row_count/s);
  assert.match(reconcileAction, /blocking_item_count/);
  assert.match(evidence, /security_audit_receipts/);
  assert.match(evidence, /before_checksum/);
  assert.match(evidence, /receipt_checksum/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose eleven matching security operations", () => {
  const paths = [
    "/api/v1/platform/security/policy-versions",
    "/api/v1/platform/security/policy-versions/{policyVersion}/approval",
    "/api/v1/platform/security/privacy-rights-requests",
    "/api/v1/platform/security/privacy-rights-requests/{rightsRequest}/decision",
    "/api/v1/platform/security/key-rotations",
    "/api/v1/platform/security/key-rotations/{keyRotation}/approval",
    "/api/v1/platform/security/vendor-assessments",
    "/api/v1/platform/security/findings",
    "/api/v1/platform/security/findings/{finding}/transitions",
    "/api/v1/platform/security/attestations",
    "/api/v1/platform/security/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path), path);
  for (const route of [
    "platform/security/policy-versions",
    "platform/security/privacy-rights-requests",
    "platform/security/key-rotations",
    "platform/security/vendor-assessments",
    "platform/security/findings",
    "platform/security/attestations",
    "platform/security/reconciliations",
  ]) {
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const method of [
    "stageSecurityPolicyVersion",
    "approveSecurityPolicyVersion",
    "registerPrivacyRightsRequest",
    "decidePrivacyRightsRequest",
    "requestEncryptionKeyRotation",
    "approveEncryptionKeyRotation",
    "recordVendorSecurityAssessment",
    "openSecurityFinding",
    "transitionSecurityFinding",
    "recordComplianceAttestation",
    "recordPlatformSecurityReconciliation",
  ]) {
    assert.match(controller + typescript + dart, new RegExp(method));
  }
  assert.match(routes, /prefix\('v1\/platform\/security'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.security\.policies\.request/);
  assert.match(provider, /platform\.security\.keys\.approve/);
});

test("Security, Privacy and Compliance Center exposes every governed control surface", () => {
  for (const label of [
    "Security, privacy & compliance center",
    "Data classification & retention",
    "Privacy rights desk",
    "Security finding lifecycle",
    "Encryption & vendor assurance",
    "Compliance attestations",
    "Immutable security audit stream",
    "Source evidence only — runtime security acceptance pending",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /setPolicyState/);
  assert.match(workspace, /setRightsState/);
  assert.match(workspace, /setKeyRotationState/);
  assert.match(workspace, /setFindingState/);
  assert.match(workspace, /setReconciliationState/);
  assert.match(delivery, /Platform security, privacy and compliance completion/);
  assert.match(delivery, /Platform security, privacy and compliance completion[\s\S]*state: "Source complete"/);
  assert.match(phaseStatus, /planned control-plane source slices implemented; runtime acceptance pending/);
});

test("sanitized security rehearsal passes 44 rows and 18 controls", () => {
  const report = reconcilePlatformSecurity(fixture);
  assert.equal(report.report_version, "phase-2-platform-security-v1");
  assert.equal(report.summary.source_rows, 44);
  assert.equal(report.summary.target_rows, 44);
  assert.equal(report.summary.checks, 18);
  assert.equal(report.summary.passed_checks, 18);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation rejects privacy leaks, self approval, policy drift, weak keys, invalid findings and orphan audit", () => {
  const forged = structuredClone(fixture);
  forged.policies[0].email = "forbidden@example.test";
  forged.policies[1].version = 1;
  forged.policies[2].approved_by_hash = forged.policies[2].requested_by_hash;
  forged.rights_requests[0].due_at = "2026-12-31T00:00:00.000Z";
  forged.rights_requests[1].decided_by_hash = forged.rights_requests[1].requested_by_hash;
  forged.key_rotations[0].target_version_checksum = forged.key_rotations[0].current_version_checksum;
  forged.key_rotations[2].approved_by_hash = forged.key_rotations[2].requested_by_hash;
  forged.vendor_assessments[0].critical_finding_count = 1;
  forged.findings[0].events[1].from_status = "detected";
  forged.findings[1].events.at(-1).actor_hash = forged.findings[1].owner_hash;
  forged.attestations[0].passed_control_count = 94;
  forged.audit_receipts[0].aggregate_id = "missing-aggregate";
  const report = reconcilePlatformSecurity(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  for (const issue of [
    "direct_identifier_or_secret",
    "non_monotonic_policy",
    "policy_self_approval",
    "rights_deadline_drift",
    "rights_self_decision",
    "key_version_not_changed",
    "key_self_approval",
    "vendor_risk_mismatch",
    "invalid_finding_timeline",
    "finding_self_resolution",
    "invalid_attestation_totals",
    "orphan_audit_receipt",
  ]) {
    assert.ok(report.review_items.some((item) => item.issue_type === issue), issue);
  }
});

test("acceptance and migration map keep real compliance and security runtime gates open", async () => {
  for (const file of [
    "docs/PHASE_2_PLATFORM_SECURITY_ACCEPTANCE.md",
    "docs/migration/PHASE_2_PLATFORM_SECURITY_MAP.md",
    "docs/migration/phase-2-platform-security-sample-rehearsal-report.json",
    "packages/api-contracts/generated/typescript/platform-security-client.ts",
    "apps/mobile/lib/api/generated/platform_security_api.dart",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as a completed\s+external audit/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not ready for production\*\*/);
});
