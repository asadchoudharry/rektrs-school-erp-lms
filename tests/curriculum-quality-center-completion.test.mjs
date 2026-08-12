import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileCurriculumQualityCenter } from "../tools/data-reconciliation/reconcile_curriculum_quality_center.mjs";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [migration, operations, controller, routes, provider, openapi, typescript, dart, workspace, shell, styles, acceptance, migrationMap, phaseStatus, parity, delivery, fixtureText] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_31_080000_create_curriculum_quality_center.php"),
  read("apps/platform/app/Domain/Academics/GovernedCurriculumQualityOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Academics/CurriculumQualityCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/curriculum-quality-client.ts"),
  read("apps/mobile/lib/api/generated/curriculum_quality_api.dart"),
  read("app/curriculum-quality-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/CURRICULUM_QUALITY_CENTER_ACCEPTANCE.md"),
  read("docs/migration/CURRICULUM_QUALITY_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/curriculum-quality-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("curriculum quality migration creates fourteen forced-RLS evidence tables", () => {
  for (const table of [
    "curriculum_policy_versions", "curriculum_frameworks", "curriculum_outcomes",
    "curriculum_maps", "curriculum_units", "lesson_plans", "lesson_plan_resources",
    "teaching_evidence", "curriculum_homework_links", "academic_observations",
    "coverage_recovery_plans", "academic_calendar_events", "curriculum_reconciliations",
    "curriculum_audit_receipts",
  ]) assert.match(migration, new RegExp(`Schema::create\\('${table}'`), table);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.match(migration, /unique\(\['tenant_id', 'curriculum_unit_id', 'lesson_date', 'version'\]\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|cnic|passport|address|narrative|salary|secret|password)'/);
});

test("curriculum workflows enforce versioned outcomes, separate approvals and evidence-bound improvement", () => {
  for (const invariant of [
    "Curriculum policy versions must advance monotonically without gaps",
    "Curriculum policy approval requires exact evidence and a different authorized actor",
    "Curriculum map approval requires exact outcome coverage and a different authorized actor",
    "Curriculum units require a published outcome map",
    "Lesson-plan approval requires exact objectives, assessment and a different authorized reviewer",
    "Teaching evidence requires an approved lesson-plan version",
    "Academic observation requires an independent authorized observer",
    "Coverage recovery requires separate approval and execution ownership",
    "Curriculum reconciliation requires exact control totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /curriculum\.lesson\.approve/);
  assert.match(provider, /hasTenantPermission\(\$permission\)/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose sixteen curriculum-quality operations", () => {
  const paths = [
    "/api/v1/curriculum-quality/catalog",
    "/api/v1/curriculum-quality/policies",
    "/api/v1/curriculum-quality/policies/{policy}/approval",
    "/api/v1/curriculum-quality/frameworks",
    "/api/v1/curriculum-quality/frameworks/{framework}/outcomes",
    "/api/v1/curriculum-quality/maps",
    "/api/v1/curriculum-quality/maps/{map}/approval",
    "/api/v1/curriculum-quality/maps/{map}/units",
    "/api/v1/curriculum-quality/units/{unit}/lesson-plans",
    "/api/v1/curriculum-quality/lesson-plans/{lesson}/approval",
    "/api/v1/curriculum-quality/lesson-plans/{lesson}/teaching-evidence",
    "/api/v1/curriculum-quality/lesson-plans/{lesson}/homework-links",
    "/api/v1/curriculum-quality/lesson-plans/{lesson}/observations",
    "/api/v1/curriculum-quality/maps/{map}/recovery-plans",
    "/api/v1/curriculum-quality/calendar-events",
    "/api/v1/curriculum-quality/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replaceAll("{policy}", "${policyId}").replaceAll("{framework}", "${frameworkId}").replaceAll("{map}", "${mapId}").replaceAll("{unit}", "${unitId}").replaceAll("{lesson}", "${lessonId}");
    const dartPath = path.replaceAll("{policy}", "$policyId").replaceAll("{framework}", "$frameworkId").replaceAll("{map}", "$mapId").replaceAll("{unit}", "$unitId").replaceAll("{lesson}", "$lessonId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/curriculum-quality'\)/);
  assert.match(controller, /score_basis_points/);
  assert.match(controller, /blocking_item_count/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Academic Quality workspace covers the complete governed journey", () => {
  for (const label of [
    "Plan with intent. Teach with evidence. Improve with trust.",
    "Approve curriculum map",
    "Approve lesson-plan version",
    "Record teaching evidence",
    "Approve coverage recovery",
    "Run 22-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /CurriculumQualityWorkspace/);
  assert.match(shell, /active === "academics"/);
  assert.match(styles, /\.curriculum-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized curriculum rehearsal passes 58 rows and 22 controls without claiming production", () => {
  const report = reconcileCurriculumQualityCenter(fixture);
  assert.equal(report.report_version, "curriculum-quality-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 58);
  assert.equal(report.summary.checks, 22);
  assert.equal(report.summary.passed_checks, 22);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /58 evidence-row \/ 22-control/);
  assert.match(acceptance, /22 passing controls/);
});

test("reconciliation rejects sensitive, foreign and uncontrolled curriculum evidence", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.evidence_groups[0].tenant_id = "53000000-0000-7000-8000-000000000999";
  forged.governance.policy_approved_by_hash = forged.governance.policy_requested_by_hash;
  forged.governance.frameworks_versioned_and_authority_bound = false;
  forged.governance.outcomes_unique_and_measurable = false;
  forged.governance.maps_complete_and_separately_approved = false;
  forged.governance.units_ordered_and_calendar_balanced = false;
  forged.governance.lesson_versions_outcome_and_assessment_bound = false;
  forged.governance.lesson_actor_separation = false;
  forged.governance.resources_scanned_and_accessible = false;
  forged.governance.teaching_evidence_approved_plan_bound = false;
  forged.governance.homework_outcome_and_rubric_bound = false;
  forged.governance.observations_independent_and_bounded = false;
  forged.governance.recovery_approval_and_ownership_separated = false;
  forged.governance.calendar_session_and_timezone_bound = false;
  forged.governance.audit_receipts_linked = false;
  forged.controls[0].passed = false;
  const report = reconcileCurriculumQualityCenter(forged);
  const issues = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_sensitive_teacher_data", "cross_tenant_curriculum_row", "invalid_curriculum_policy_approval",
    "invalid_curriculum_framework", "invalid_curriculum_outcome", "invalid_curriculum_map",
    "invalid_curriculum_unit_sequence", "invalid_lesson_plan_alignment", "invalid_lesson_plan_approval",
    "unsafe_or_inaccessible_lesson_resource", "orphan_teaching_evidence", "invalid_curriculum_homework_link",
    "invalid_academic_observation", "invalid_coverage_recovery", "invalid_academic_calendar_event",
    "orphan_curriculum_audit_receipt", "curriculum_control_total_drift",
  ]) assert.ok(issues.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("scope and migration evidence apply legacy Lesson Plan and Annual Calendar without overclaiming runtime", async () => {
  assert.match(parity, /LEG-CORE-28.*Curriculum, Lesson Planning & Academic Quality Center.*source applied/);
  assert.match(parity, /LEG-CORE-29.*Curriculum, Lesson Planning & Academic Quality Center.*source applied/);
  assert.match(migrationMap, /Do not infer teaching completion from timetable presence/);
  assert.match(migrationMap, /ready_for_production: true/);
  await access(new URL("docs/migration/phase-curriculum-quality-center-sample-rehearsal-report.json", root));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(phaseStatus, /58-row\/22-control curriculum reconciliation/);
  assert.match(delivery, /Curriculum, Lesson Planning & Academic Quality Control Center/);
});
