import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileCampusSafetyCenter } from "../tools/data-reconciliation/reconcile_campus_safety_center.mjs";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [migration, operations, controller, routes, provider, openapi, typescript, dart, workspace, shell, styles, acceptance, migrationMap, phaseStatus, parity, delivery, fixtureText] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_090000_create_campus_safety_center.php"),
  read("apps/platform/app/Domain/CampusSafety/GovernedCampusSafetyOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/CampusSafety/CampusSafetyCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/campus-safety-client.ts"),
  read("apps/mobile/lib/api/generated/campus_safety_api.dart"),
  read("app/campus-safety-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/CAMPUS_SAFETY_CENTER_ACCEPTANCE.md"),
  read("docs/migration/CAMPUS_SAFETY_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/campus-safety-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("campus safety migration creates fourteen forced-RLS evidence tables", () => {
  for (const table of [
    "campus_safety_policy_versions", "campus_safety_risk_plans", "campus_safety_drills",
    "campus_safety_drill_observations", "campus_safety_incidents", "campus_safety_incident_events",
    "campus_safety_accountability_snapshots", "campus_safety_missing_person_cases",
    "campus_safety_reunification_sessions", "campus_safety_reunification_receipts",
    "campus_safety_public_updates", "campus_safety_after_action_reviews",
    "campus_safety_reconciliations", "campus_safety_audit_receipts",
  ]) assert.match(migration, new RegExp(`Schema::create\\('${table}'`), table);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|cnic|passport|address|narrative|password|secret)'/);
});

test("campus safety workflows enforce controlled command, exact accountability and authority-bound reunification", () => {
  for (const invariant of [
    "Campus-safety policy versions must advance monotonically without gaps",
    "Campus-safety policy approval requires exact evidence and a different authorized actor",
    "Campus incident and drill execution require an active, campus-scoped, in-review risk plan",
    "Every drill zone must balance expected, accounted and exception totals",
    "Campus-safety incident events must be strictly monotonic",
    "An incident cannot resolve while a missing-person case remains open",
    "Accountability snapshot must balance safe, assisted, missing and unknown totals exactly",
    "Missing-person escalation requires a snapshot with a missing count",
    "Reunification release requires an open session and verified guardian authority evidence",
    "Emergency public updates require a separate authorized approver",
    "After-action closure requires a resolved incident and independent approval",
    "Campus-safety reconciliation requires exact control totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /campus_safety\.command/);
  assert.match(provider, /hasTenantPermission\('campus_safety\.approve'\)/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose fifteen campus-safety operations", () => {
  const paths = [
    "/api/v1/campus-safety/catalog",
    "/api/v1/campus-safety/policies",
    "/api/v1/campus-safety/policies/{policy}/approval",
    "/api/v1/campus-safety/risk-plans",
    "/api/v1/campus-safety/drills",
    "/api/v1/campus-safety/drills/{drill}/completion",
    "/api/v1/campus-safety/incidents",
    "/api/v1/campus-safety/incidents/{incident}/transitions",
    "/api/v1/campus-safety/incidents/{incident}/accountability-snapshots",
    "/api/v1/campus-safety/incidents/{incident}/missing-persons",
    "/api/v1/campus-safety/incidents/{incident}/reunification-sessions",
    "/api/v1/campus-safety/reunification-sessions/{session}/receipts",
    "/api/v1/campus-safety/incidents/{incident}/public-updates",
    "/api/v1/campus-safety/incidents/{incident}/after-action",
    "/api/v1/campus-safety/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replaceAll("{policy}", "${policyId}").replaceAll("{drill}", "${drillId}").replaceAll("{incident}", "${incidentId}").replaceAll("{session}", "${sessionId}");
    const dartPath = path.replaceAll("{policy}", "$policyId").replaceAll("{drill}", "$drillId").replaceAll("{incident}", "$incidentId").replaceAll("{session}", "$sessionId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/campus-safety'\)/);
  assert.match(controller, /guardian_rules_checksum/);
  assert.match(controller, /blocking_item_count/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Campus Safety workspace covers command, accountability, reunification, drills and assurance", () => {
  for (const label of [
    "Protect every person. Account for every decision.",
    "Advance governed command state",
    "Capture balanced accountability snapshot",
    "Verify next guardian & release",
    "Complete balanced drill record",
    "Run 21-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /StudentCareWorkspace/);
  assert.match(shell, /isCampusSafetySuite = active === "campus-safety"/);
  assert.match(styles, /\.safety-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized campus-safety rehearsal passes 52 rows and 21 controls without claiming production", () => {
  const report = reconcileCampusSafetyCenter(fixture);
  assert.equal(report.report_version, "campus-safety-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 52);
  assert.equal(report.summary.checks, 21);
  assert.equal(report.summary.passed_checks, 21);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /52 evidence rows/);
  assert.match(acceptance, /21\/21/);
});

test("reconciliation rejects sensitive, foreign and uncontrolled emergency evidence", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.evidence_groups[0].tenant_id = "52000000-0000-7000-8000-000000000999";
  forged.governance.policy_approved_by_hash = forged.governance.policy_requested_by_hash;
  forged.governance.active_plan_in_review = false;
  forged.governance.drill_observations_balanced = false;
  forged.governance.incident_events_monotonic = false;
  forged.governance.accountability_balanced = false;
  forged.governance.missing_people_snapshot_bound = false;
  forged.governance.reunification_release_keys_unique = false;
  forged.governance.guardian_authority_verified = false;
  forged.governance.public_update_separate_approval = false;
  forged.governance.after_action_independent_closure = false;
  forged.governance.audit_receipts_linked = false;
  forged.controls[0].passed = false;
  const report = reconcileCampusSafetyCenter(forged);
  const issues = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_safety_narrative", "cross_tenant_safety_row", "invalid_safety_policy_approval",
    "inactive_or_stale_risk_plan", "unbalanced_drill_observation", "invalid_incident_command_sequence",
    "unbalanced_accountability_snapshot", "orphan_missing_person_case", "duplicate_reunification_release",
    "unverified_reunification_authority", "unapproved_public_update", "invalid_after_action_review",
    "orphan_safety_audit_receipt", "campus_safety_control_total_drift",
  ]) assert.ok(issues.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("scope and migration evidence map safety, communications, transport, visitors and care without duplication", async () => {
  assert.match(parity, /SPEC-24.*Campus Safety, Emergency Response & Reunification Center.*source applied/);
  assert.match(migrationMap, /Do not infer person safety from notification delivery/);
  assert.match(migrationMap, /ready_for_production: true/);
  await access(new URL("docs/migration/phase-campus-safety-center-sample-rehearsal-report.json", root));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(phaseStatus, /52-row\/21-control campus-safety reconciliation/);
  assert.match(delivery, /Campus Safety, Emergency Response & Reunification Control Center/);
});
