import { readFile } from "node:fs/promises";

const directIdentifierKeys = new Set([
  "name", "email", "phone", "mobile", "cnic", "student_number", "roll_number",
  "password", "secret", "token", "access_token", "refresh_token",
]);

function hasDirectIdentifier(value) {
  if (Array.isArray(value)) return value.some(hasDirectIdentifier);
  if (!value || typeof value !== "object") {
    return typeof value === "string" && /(?:[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,})/i.test(value);
  }
  return Object.entries(value).some(([key, nested]) => directIdentifierKeys.has(key.toLowerCase()) || hasDirectIdentifier(nested));
}

function duplicates(rows, key) {
  const seen = new Set();
  return rows.filter((row) => {
    const value = row[key];
    if (seen.has(value)) return true;
    seen.add(value);
    return false;
  });
}

const isHash = (value) => typeof value === "string" && /^[a-f0-9]{64}$/.test(value);

export function reconcileAcademicYearRollover(dataset) {
  const reviewItems = [];
  const add = (condition, issueType, detail) => {
    if (!condition) reviewItems.push({ issue_type: issueType, detail });
    return condition;
  };

  const plans = dataset.plans ?? [];
  const readiness = dataset.readiness ?? [];
  const decisions = dataset.decisions ?? [];
  const approvals = dataset.approvals ?? [];
  const chunks = dataset.chunks ?? [];
  const reconciliations = dataset.reconciliations ?? [];
  const rollbacks = dataset.rollbacks ?? [];
  const auditReceipts = dataset.audit_receipts ?? [];
  const planById = new Map(plans.map((row) => [row.id, row]));
  const decisionsByPlan = new Map();
  const chunksByPlan = new Map();
  for (const decision of decisions) decisionsByPlan.set(decision.plan_id, [...(decisionsByPlan.get(decision.plan_id) ?? []), decision]);
  for (const chunk of chunks) chunksByPlan.set(chunk.plan_id, [...(chunksByPlan.get(chunk.plan_id) ?? []), chunk]);

  const checks = [
    add(dataset.metadata?.contains_direct_identifiers === false && !hasDirectIdentifier(dataset), "direct_identifier_or_secret", "Fixture contains direct learner identity or a secret."),
    add(duplicates(plans, "plan_key_hash").length === 0, "duplicate_rollover_plan", "Rollover plan identity is duplicated."),
    add(plans.every((row) => row.source_session_id !== row.target_session_id
      && isHash(row.source_scope_checksum)
      && isHash(row.target_structure_checksum)
      && isHash(row.rollback_checkpoint_checksum)), "invalid_rollover_plan", "Plan lacks distinct sessions or immutable source/target/rollback evidence."),
    add(duplicates(readiness, "snapshot_key_hash").length === 0, "duplicate_readiness_snapshot", "Readiness snapshot identity is duplicated."),
    add(readiness.every((row) => planById.has(row.plan_id)
      && row.expected_result_lock_count === row.observed_result_lock_count
      && row.open_finance_item_count === 0
      && row.unresolved_attendance_item_count === 0
      && row.structure_mapping_blocker_count === 0
      && row.control_count === row.passed_control_count
      && row.status === "ready"), "readiness_control_failed", "Results, finance, attendance, structure or readiness controls are incomplete."),
    add(duplicates(decisions, "decision_key_hash").length === 0
      && duplicates(decisions, "student_reference_hash").length === 0, "duplicate_student_decision", "A learner has duplicate rollover identity or decision evidence."),
    add(decisions.every((row) => planById.has(row.plan_id)
      && isHash(row.student_reference_hash)
      && isHash(row.source_section_reference_hash)
      && (!["promote", "retain", "transfer"].includes(row.decision) || isHash(row.target_section_reference_hash))
      && row.fee_carry_forward_minor >= 0), "invalid_student_decision", "Decision lacks a plan, pseudonymous identity, target mapping or valid carry-forward."),
    add(plans.every((plan) => (decisionsByPlan.get(plan.id) ?? []).length === plan.expected_student_count), "decision_coverage_drift", "Student decision count differs from the frozen plan population."),
    add(plans.every((plan) => {
      const sequence = (decisionsByPlan.get(plan.id) ?? []).map((row) => row.sequence).sort((a, b) => a - b);
      return sequence.every((value, index) => value === index + 1);
    }), "decision_sequence_gap", "Student decision sequence is not monotonic and complete."),
    add(approvals.every((row) => planById.has(row.plan_id)
      && row.requested_by_hash !== row.approved_by_hash
      && isHash(row.decision_set_checksum)
      && isHash(row.approval_evidence_checksum)), "rollover_self_approval", "Approval is self-approved or lacks immutable evidence."),
    add(duplicates(chunks, "chunk_key_hash").length === 0, "duplicate_execution_chunk", "Chunk identity is duplicated."),
    add(plans.every((plan) => {
      const rows = [...(chunksByPlan.get(plan.id) ?? [])].sort((a, b) => a.sequence - b.sequence);
      return rows.every((row, index) => row.sequence === index + 1
        && row.source_row_count === row.target_row_count
        && row.target_row_count === row.promoted_count + row.retained_count + row.graduated_count + row.closed_count
        && row.ledger_debit_minor === row.ledger_credit_minor
        && isHash(row.chunk_receipt_checksum));
    }), "execution_chunk_control_drift", "Chunk sequence, row classification, ledger or receipt evidence is invalid."),
    add(plans.every((plan) => {
      const planDecisions = decisionsByPlan.get(plan.id) ?? [];
      const planChunks = chunksByPlan.get(plan.id) ?? [];
      const count = (decision) => planDecisions.filter((row) => row.decision === decision).length;
      return count("promote") + count("transfer") === planChunks.reduce((sum, row) => sum + row.promoted_count, 0)
        && count("retain") === planChunks.reduce((sum, row) => sum + row.retained_count, 0)
        && count("graduate") === planChunks.reduce((sum, row) => sum + row.graduated_count, 0)
        && count("withdraw") === planChunks.reduce((sum, row) => sum + row.closed_count, 0);
    }), "decision_chunk_classification_drift", "Executed classification does not equal the approved decision set."),
    add(reconciliations.every((row) => {
      const planDecisions = decisionsByPlan.get(row.plan_id) ?? [];
      const planChunks = chunksByPlan.get(row.plan_id) ?? [];
      const sourceRows = planChunks.reduce((sum, item) => sum + item.source_row_count, 0);
      const targetRows = planChunks.reduce((sum, item) => sum + item.target_row_count, 0);
      const debit = planChunks.reduce((sum, item) => sum + item.ledger_debit_minor, 0);
      const credit = planChunks.reduce((sum, item) => sum + item.ledger_credit_minor, 0);
      return row.decision_count === planDecisions.length
        && row.source_row_count === sourceRows
        && row.target_row_count === targetRows
        && sourceRows === targetRows
        && row.ledger_debit_minor === debit
        && row.ledger_credit_minor === credit
        && debit === credit;
    }), "reconciliation_control_drift", "Decision, row or balanced-ledger reconciliation differs from execution evidence."),
    add(reconciliations.every((row) => row.control_count === row.passed_control_count
      && row.blocking_item_count === 0
      && row.status === "passed"), "reconciliation_blocker", "Not every academic-year reconciliation control passed."),
    add(rollbacks.every((row) => planById.get(row.plan_id)?.rollback_checkpoint_checksum === row.checkpoint_checksum
      && row.expected_restore_count === row.observed_restore_count
      && row.requested_by_hash !== row.verified_by_hash
      && isHash(row.restore_checksum)), "rollback_control_failed", "Rollback lacks the original checkpoint, exact restore total or separate verifier."),
    add(auditReceipts.every((row) => planById.has(row.aggregate_id)
      && isHash(row.actor_hash)
      && isHash(row.evidence_checksum)), "orphan_audit_receipt", "Audit receipt lacks a plan or immutable actor/evidence hash."),
    add(plans.every((plan) => {
      const events = new Set(auditReceipts.filter((row) => row.aggregate_id === plan.id).map((row) => row.event_type));
      return ["plan.created", "readiness.recorded", "decision.recorded", "approved", "chunk.committed", "reconciled", "completed"]
        .every((event) => events.has(event));
    }), "audit_chain_incomplete", "Rollover audit chain is missing a governed state transition."),
  ];

  const passedChecks = checks.filter(Boolean).length;
  const evidenceRows = plans.length + readiness.length + decisions.length + approvals.length + chunks.length
    + reconciliations.length + rollbacks.length + auditReceipts.length;

  return {
    report_version: "academic-year-rollover-v1",
    generated_from: "sanitized_academic_year_rollover_fixture",
    summary: {
      evidence_rows: evidenceRows,
      plans: plans.length,
      readiness_snapshots: readiness.length,
      student_decisions: decisions.length,
      approvals: approvals.length,
      execution_chunks: chunks.length,
      reconciliation_runs: reconciliations.length,
      rollback_receipts: rollbacks.length,
      audit_receipts: auditReceipts.length,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.length,
      ready_for_rehearsal: reviewItems.length === 0,
      ready_for_production: false,
    },
    review_items: reviewItems,
  };
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) {
  const fixturePath = process.argv[2];
  if (!fixturePath) throw new Error("Usage: node reconcile_academic_year_rollover.mjs <fixture.json>");
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileAcademicYearRollover(fixture), null, 2)}\n`);
}
