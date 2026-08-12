const expectedControls = new Set([
  "tenant_isolation", "sanitized_minimum_disclosure", "policy_version_monotonicity",
  "policy_actor_separation", "framework_authority_binding", "framework_version_integrity",
  "outcome_code_uniqueness", "outcome_assessment_alignment", "map_outcome_completeness",
  "map_actor_separation", "unit_sequence_integrity", "unit_calendar_balance",
  "lesson_version_integrity", "lesson_outcome_alignment", "lesson_actor_separation",
  "resource_scan_and_accessibility", "teaching_evidence_linkage", "homework_outcome_linkage",
  "observation_independence", "recovery_governance", "calendar_session_integrity",
  "exact_control_totals",
]);

const checksum = /^[a-f0-9]{64}$/;
const forbiddenKeys = /(^|_)(name|email|phone|cnic|passport|address|narrative|salary|secret|password)$/i;

function hasForbidden(value) {
  if (!value || typeof value !== "object") return false;
  return Object.entries(value).some(([key, child]) => forbiddenKeys.test(key) || hasForbidden(child));
}

export function reconcileCurriculumQualityCenter(fixture) {
  const reviewItems = [];
  const metadata = fixture.metadata ?? {};
  const groups = Array.isArray(fixture.evidence_groups) ? fixture.evidence_groups : [];
  const governance = fixture.governance ?? {};
  const controls = Array.isArray(fixture.controls) ? fixture.controls : [];
  const add = (issue_type, detail) => reviewItems.push({ issue_type, detail, blocking: true });

  if (hasForbidden(fixture)) add("direct_identifier_or_sensitive_teacher_data", "Fixture contains a direct identifier or sensitive teacher outcome.");
  if (!checksum.test(metadata.snapshot_checksum ?? "")) add("invalid_curriculum_snapshot_checksum", "Snapshot checksum is missing or invalid.");
  if (groups.some((group) => group.tenant_id !== metadata.tenant_id)) add("cross_tenant_curriculum_row", "Evidence group belongs to another tenant.");
  if (groups.some((group) => !Number.isInteger(group.count) || group.count < 0 || !checksum.test(group.checksum ?? ""))) {
    add("invalid_curriculum_evidence_group", "Evidence group count or checksum is invalid.");
  }
  if (governance.policy_requested_by_hash === governance.policy_approved_by_hash) add("invalid_curriculum_policy_approval", "Policy requester approved the same version.");
  if (!governance.frameworks_versioned_and_authority_bound) add("invalid_curriculum_framework", "Framework authority or version evidence is invalid.");
  if (!governance.outcomes_unique_and_measurable) add("invalid_curriculum_outcome", "Outcome code or assessment evidence is invalid.");
  if (!governance.maps_complete_and_separately_approved) add("invalid_curriculum_map", "Curriculum map is incomplete or self-approved.");
  if (!governance.units_ordered_and_calendar_balanced) add("invalid_curriculum_unit_sequence", "Curriculum units are not ordered or calendar balanced.");
  if (!governance.lesson_versions_outcome_and_assessment_bound) add("invalid_lesson_plan_alignment", "Lesson version lacks outcome or assessment linkage.");
  if (!governance.lesson_actor_separation) add("invalid_lesson_plan_approval", "Lesson preparer approved the same version.");
  if (!governance.resources_scanned_and_accessible) add("unsafe_or_inaccessible_lesson_resource", "Lesson resource scan or accessibility evidence is incomplete.");
  if (!governance.teaching_evidence_approved_plan_bound) add("orphan_teaching_evidence", "Teaching evidence does not resolve to an approved lesson-plan version.");
  if (!governance.homework_outcome_and_rubric_bound) add("invalid_curriculum_homework_link", "Homework lacks outcome or rubric linkage.");
  if (!governance.observations_independent_and_bounded) add("invalid_academic_observation", "Observation is self-authored, unbounded or lacks rubric evidence.");
  if (!governance.recovery_approval_and_ownership_separated) add("invalid_coverage_recovery", "Recovery approval and execution ownership are not separated.");
  if (!governance.calendar_session_and_timezone_bound) add("invalid_academic_calendar_event", "Calendar event lacks session or timezone integrity.");
  if (!governance.audit_receipts_linked) add("orphan_curriculum_audit_receipt", "Audit receipt does not resolve to a governed aggregate.");

  const controlCodes = new Set(controls.map((control) => control.code));
  if (controls.length !== 22 || [...expectedControls].some((code) => !controlCodes.has(code)) || controls.some((control) => control.passed !== true)) {
    add("curriculum_control_total_drift", "The exact 22-control set is incomplete or failed.");
  }

  const evidenceRows = groups.reduce((total, group) => total + (Number.isInteger(group.count) ? group.count : 0), 0);
  if (evidenceRows !== 58) add("curriculum_evidence_row_drift", `Expected 58 evidence rows, received ${evidenceRows}.`);

  return {
    report_version: "curriculum-quality-reconciliation-v1",
    generated_at: new Date().toISOString(),
    summary: {
      evidence_rows: evidenceRows,
      checks: 22,
      passed_checks: reviewItems.length === 0 ? 22 : Math.max(0, 22 - reviewItems.length),
      blocking_items: reviewItems.length,
      ready_for_rehearsal: reviewItems.length === 0,
      ready_for_production: false,
    },
    control_totals: Object.fromEntries(groups.map((group) => [group.type, group.count])),
    review_items: reviewItems,
  };
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) {
  const { readFile } = await import("node:fs/promises");
  const fixture = JSON.parse(await readFile(process.argv[2], "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileCurriculumQualityCenter(fixture), null, 2)}\n`);
}
