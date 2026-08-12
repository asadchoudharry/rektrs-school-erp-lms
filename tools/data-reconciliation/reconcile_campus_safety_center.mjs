const expectedControls = new Set([
  "tenant_isolation", "sanitized_minimum_disclosure", "policy_version_monotonicity",
  "policy_actor_separation", "risk_plan_scope_and_review", "roster_checksum_integrity",
  "route_and_contact_tree_integrity", "drill_zone_balance", "drill_completion_receipt",
  "incident_idempotency", "incident_command_monotonicity", "accountability_balance",
  "missing_person_snapshot_link", "missing_person_resolution_gate", "reunification_session_state",
  "guardian_authority_evidence", "duplicate_release_prevention", "public_update_separate_approval",
  "after_action_independent_closure", "audit_receipt_linkage", "exact_control_totals",
]);

const checksum = /^[a-f0-9]{64}$/;
const forbiddenKeys = /(^|_)(name|email|phone|cnic|passport|address|narrative|diagnosis|secret|password)$/i;

function hasForbidden(value) {
  if (!value || typeof value !== "object") return false;
  return Object.entries(value).some(([key, child]) => forbiddenKeys.test(key) || hasForbidden(child));
}

export function reconcileCampusSafetyCenter(fixture) {
  const reviewItems = [];
  const metadata = fixture.metadata ?? {};
  const groups = Array.isArray(fixture.evidence_groups) ? fixture.evidence_groups : [];
  const governance = fixture.governance ?? {};
  const controls = Array.isArray(fixture.controls) ? fixture.controls : [];
  const add = (issue_type, detail) => reviewItems.push({ issue_type, detail, blocking: true });

  if (hasForbidden(fixture)) add("direct_identifier_or_safety_narrative", "Fixture contains a direct identifier or free-text safety narrative.");
  if (!checksum.test(metadata.snapshot_checksum ?? "")) add("invalid_safety_snapshot_checksum", "Snapshot checksum is missing or invalid.");
  if (groups.some((group) => group.tenant_id !== metadata.tenant_id)) add("cross_tenant_safety_row", "Evidence group belongs to another tenant.");
  if (groups.some((group) => !Number.isInteger(group.count) || group.count < 0 || !checksum.test(group.checksum ?? ""))) {
    add("invalid_safety_evidence_group", "Evidence group count or checksum is invalid.");
  }
  if (governance.policy_requested_by_hash === governance.policy_approved_by_hash) add("invalid_safety_policy_approval", "Policy requester approved the same version.");
  if (!governance.active_plan_in_review) add("inactive_or_stale_risk_plan", "A plan is inactive, cross-campus or outside its review window.");
  if (!governance.drill_observations_balanced) add("unbalanced_drill_observation", "Drill zone totals do not balance.");
  if (!governance.incident_events_monotonic) add("invalid_incident_command_sequence", "Incident command events are not strictly monotonic.");
  if (!governance.accountability_balanced) add("unbalanced_accountability_snapshot", "Accountability dispositions do not equal the frozen roster.");
  if (!governance.missing_people_snapshot_bound) add("orphan_missing_person_case", "Missing-person case is not bound to a qualifying snapshot.");
  if (!governance.reunification_release_keys_unique) add("duplicate_reunification_release", "A student has more than one release in the session.");
  if (!governance.guardian_authority_verified) add("unverified_reunification_authority", "Reunification release lacks verified authority evidence.");
  if (!governance.public_update_separate_approval) add("unapproved_public_update", "Public update lacks separate authorized approval.");
  if (!governance.after_action_independent_closure) add("invalid_after_action_review", "After-action review lacks independent closure.");
  if (!governance.audit_receipts_linked) add("orphan_safety_audit_receipt", "Audit receipt does not resolve to a governed aggregate.");

  const controlCodes = new Set(controls.map((control) => control.code));
  if (controls.length !== 21 || [...expectedControls].some((code) => !controlCodes.has(code)) || controls.some((control) => control.passed !== true)) {
    add("campus_safety_control_total_drift", "The exact 21-control set is incomplete or failed.");
  }

  const evidenceRows = groups.reduce((total, group) => total + (Number.isInteger(group.count) ? group.count : 0), 0);
  if (evidenceRows !== 52) add("campus_safety_evidence_row_drift", `Expected 52 evidence rows, received ${evidenceRows}.`);

  return {
    report_version: "campus-safety-reconciliation-v1",
    generated_at: new Date().toISOString(),
    summary: {
      evidence_rows: evidenceRows,
      checks: 21,
      passed_checks: reviewItems.length === 0 ? 21 : Math.max(0, 21 - reviewItems.length),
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
  process.stdout.write(`${JSON.stringify(reconcileCampusSafetyCenter(fixture), null, 2)}\n`);
}
