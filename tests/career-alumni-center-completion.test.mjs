import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileCareerAlumniCenter } from "../tools/data-reconciliation/reconcile_career_alumni_center.mjs";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [migration, operations, controller, routes, provider, openapi, typescript, dart, workspace, shell, styles, acceptance, migrationMap, phaseStatus, parity, delivery, fixtureText] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_100000_create_career_alumni_center.php"),
  read("apps/platform/app/Domain/Career/GovernedCareerAlumniOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Career/CareerAlumniCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/career-alumni-client.ts"),
  read("apps/mobile/lib/api/generated/career_alumni_api.dart"),
  read("app/career-alumni-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/CAREER_ALUMNI_CENTER_ACCEPTANCE.md"),
  read("docs/migration/CAREER_ALUMNI_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/career-alumni-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("career and alumni migration creates thirteen forced-RLS evidence tables", () => {
  for (const table of [
    "career_policy_versions", "learner_portfolios", "portfolio_evidence_items",
    "portfolio_publication_receipts", "career_opportunities", "career_applications",
    "career_application_events", "career_placements", "alumni_profiles",
    "alumni_mentorship_matches", "alumni_engagements", "career_reconciliations",
    "career_audit_receipts",
  ]) assert.match(migration, new RegExp(`Schema::create\\('${table}'`), table);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.match(migration, /unique\(\['tenant_id', 'opportunity_id', 'learner_reference_hash'\]\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|cnic|passport|address|narrative|salary|secret|password)'/);
});

test("career workflows enforce verified portfolios, fair opportunities, ordered decisions and safe alumni engagement", () => {
  for (const invariant of [
    "Career policy versions must advance monotonically without gaps",
    "Career policy approval requires exact evidence and a different authorized actor",
    "Portfolio publication requires verified evidence and a separate authorized approver",
    "Opportunity approval requires exact fairness evidence and a different authorized actor",
    "Application requires an open approved opportunity and a published portfolio",
    "Career application events must be strictly monotonic",
    "Placement verification requires a selected or accepted application",
    "Alumni transition requires final graduation evidence",
    "Mentorship requires active alumni consent and safeguarding evidence",
    "Career and alumni reconciliation requires exact control totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /career\.placement/);
  assert.match(provider, /hasTenantPermission\('career\.approve'\)/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose fifteen career and alumni operations", () => {
  const paths = [
    "/api/v1/career-alumni/catalog",
    "/api/v1/career-alumni/policies",
    "/api/v1/career-alumni/policies/{policy}/approval",
    "/api/v1/career-alumni/portfolios",
    "/api/v1/career-alumni/portfolios/{portfolio}/evidence",
    "/api/v1/career-alumni/portfolios/{portfolio}/publication",
    "/api/v1/career-alumni/opportunities",
    "/api/v1/career-alumni/opportunities/{opportunity}/approval",
    "/api/v1/career-alumni/opportunities/{opportunity}/applications",
    "/api/v1/career-alumni/applications/{application}/transitions",
    "/api/v1/career-alumni/placements",
    "/api/v1/career-alumni/alumni/transitions",
    "/api/v1/career-alumni/mentorships",
    "/api/v1/career-alumni/engagements",
    "/api/v1/career-alumni/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replaceAll("{policy}", "${policyId}").replaceAll("{portfolio}", "${portfolioId}").replaceAll("{opportunity}", "${opportunityId}").replaceAll("{application}", "${applicationId}");
    const dartPath = path.replaceAll("{policy}", "$policyId").replaceAll("{portfolio}", "$portfolioId").replaceAll("{opportunity}", "$opportunityId").replaceAll("{application}", "$applicationId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/career-alumni'\)/);
  assert.match(controller, /fairness_review_checksum/);
  assert.match(controller, /blocking_item_count/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Career and Alumni workspace covers the complete governed journey", () => {
  for (const label of [
    "Build evidence. Open opportunity. Keep lifelong trust.",
    "Publish verified portfolio",
    "Approve fair-access opportunity",
    "Advance application decision",
    "Verify placement evidence",
    "Transition graduate to alumni",
    "Create safeguarded mentorship",
    "Run 22-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /CareerAlumniWorkspace/);
  assert.match(shell, /active === "ecosystem"/);
  assert.match(styles, /\.career-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized career rehearsal passes 56 rows and 22 controls without claiming production", () => {
  const report = reconcileCareerAlumniCenter(fixture);
  assert.equal(report.report_version, "career-alumni-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 56);
  assert.equal(report.summary.checks, 22);
  assert.equal(report.summary.passed_checks, 22);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /56 evidence-row/);
  assert.match(acceptance, /22\/22/);
});

test("reconciliation rejects sensitive, foreign and uncontrolled career evidence", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.evidence_groups[0].tenant_id = "52000000-0000-7000-8000-000000000999";
  forged.governance.policy_approved_by_hash = forged.governance.policy_requested_by_hash;
  forged.governance.portfolios_versioned_and_owner_scoped = false;
  forged.governance.portfolio_evidence_verified = false;
  forged.governance.publications_consent_bound_and_expiring = false;
  forged.governance.publication_actor_separation = false;
  forged.governance.providers_verified_and_fairness_reviewed = false;
  forged.governance.opportunity_actor_separation = false;
  forged.governance.applications_unique_and_in_window = false;
  forged.governance.application_events_monotonic = false;
  forged.governance.placements_application_and_provider_bound = false;
  forged.governance.alumni_graduation_and_consent_verified = false;
  forged.governance.mentorships_safeguarded_and_expiring = false;
  forged.governance.audit_receipts_linked = false;
  forged.controls[0].passed = false;
  const report = reconcileCareerAlumniCenter(forged);
  const issues = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_sensitive_outcome", "cross_tenant_career_row", "invalid_career_policy_approval",
    "invalid_portfolio_version_scope", "unverified_portfolio_evidence", "invalid_portfolio_publication",
    "invalid_portfolio_publication_approval", "unverified_or_unfair_opportunity", "invalid_opportunity_approval",
    "invalid_or_duplicate_application", "invalid_application_sequence", "orphan_or_unverified_placement",
    "invalid_alumni_transition", "unsafe_alumni_mentorship", "orphan_career_audit_receipt",
    "career_control_total_drift",
  ]) assert.ok(issues.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("scope and migration evidence apply legacy Alumni and Student CV without overclaiming runtime", async () => {
  assert.match(parity, /LEG-CORE-27.*Learner Portfolio, Career, Alumni & Placement Center.*source applied/);
  assert.match(parity, /LEG-CORE-30.*Learner Portfolio, Career, Alumni & Placement Center.*source applied/);
  assert.match(migrationMap, /Do not infer a placement from work-history text/);
  assert.match(migrationMap, /ready_for_production: true/);
  await access(new URL("docs/migration/phase-career-alumni-center-sample-rehearsal-report.json", root));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(phaseStatus, /56-row\/22-control career reconciliation/);
  assert.match(delivery, /Learner Portfolio, Career, Alumni & Placement Control Center/);
});
