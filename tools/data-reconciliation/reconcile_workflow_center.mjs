import { readFile } from "node:fs/promises";

const directIdentifierKeys = new Set([
  "name", "email", "phone", "mobile", "cnic", "student_number", "roll_number",
  "password", "secret", "token", "access_token", "refresh_token",
]);
const terminalStatuses = new Set(["completed", "rejected"]);
const isHash = (value) => typeof value === "string" && /^[a-f0-9]{64}$/.test(value);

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

export function reconcileWorkflowCenter(dataset) {
  const reviewItems = [];
  const add = (condition, issueType, detail) => {
    if (!condition) reviewItems.push({ issue_type: issueType, detail });
    return condition;
  };

  const definitions = dataset.definitions ?? [];
  const tasks = dataset.tasks ?? [];
  const assignments = dataset.assignments ?? [];
  const decisions = dataset.decisions ?? [];
  const delegations = dataset.delegations ?? [];
  const escalations = dataset.escalations ?? [];
  const reconciliations = dataset.reconciliations ?? [];
  const auditReceipts = dataset.audit_receipts ?? [];
  const tenantId = dataset.metadata?.tenant_id;
  const allRows = [definitions, tasks, assignments, decisions, delegations, escalations, reconciliations, auditReceipts].flat();
  const definitionById = new Map(definitions.map((row) => [row.id, row]));
  const taskById = new Map(tasks.map((row) => [row.id, row]));
  const assignmentTaskIds = new Set(assignments.map((row) => row.task_id));
  const decisionsByTask = new Map();
  for (const row of decisions) decisionsByTask.set(row.task_id, [...(decisionsByTask.get(row.task_id) ?? []), row]);

  const checks = [
    add(dataset.metadata?.contains_direct_identifiers === false && !hasDirectIdentifier(dataset), "direct_identifier_or_secret", "Workflow fixture contains direct identity or secret data."),
    add(typeof tenantId === "string" && allRows.every((row) => row.tenant_id === tenantId), "cross_tenant_workflow_row", "Workflow evidence crosses the fixture tenant boundary."),
    add(duplicates(definitions, "definition_key_hash").length === 0
      && new Set(definitions.map((row) => `${row.workflow_code}:${row.version}`)).size === definitions.length,
    "duplicate_workflow_definition", "Workflow definition identity or version is duplicated."),
    add(definitions.every((row) => row.status === "active"
      && row.requested_by_hash !== row.approved_by_hash
      && row.approval_quorum <= row.step_count
      && isHash(row.definition_checksum)),
    "workflow_self_approval", "Definition is inactive, self-approved or has an invalid quorum/evidence checksum."),
    add(duplicates(tasks, "task_key_hash").length === 0
      && new Set(tasks.map((row) => `${row.source_domain}:${row.source_type}:${row.source_reference_hash}`)).size === tasks.length,
    "duplicate_source_task", "A source action created more than one workflow task."),
    add(tasks.every((row) => definitionById.get(row.definition_id)?.status === "active"
      && definitionById.get(row.definition_id)?.source_domain === row.source_domain
      && isHash(row.source_reference_hash)
      && isHash(row.subject_reference_hash)
      && isHash(row.payload_checksum)),
    "orphan_workflow_reference", "Task lacks an active same-domain definition or pseudonymous source evidence."),
    add(tasks.every((row) => assignmentTaskIds.has(row.id))
      && assignments.every((row) => taskById.has(row.task_id)
        && row.sequence >= 1
        && Date.parse(row.starts_at) < Date.parse(row.expires_at)),
    "assignment_coverage_drift", "Task assignment is missing, orphaned or outside a valid active window."),
    add(decisions.every((row) => {
      const task = taskById.get(row.task_id);
      return task
        && row.expected_version < task.expected_version
        && row.decided_by_hash !== task.requested_by_hash
        && isHash(row.evidence_checksum);
    }), "workflow_self_approval", "Decision is stale, self-approved or lacks immutable evidence."),
    add(tasks.every((task) => {
      const rows = decisionsByTask.get(task.id) ?? [];
      return rows.every((row, index) => row.expected_version === index + 1);
    }), "stale_task_version", "Decision expected versions are not monotonic from the task source version."),
    add(delegations.every((row) => taskById.has(row.task_id)
      && row.requested_by_hash !== row.approved_by_hash
      && row.requested_by_hash !== row.delegate_reference_hash
      && Date.parse(row.starts_at) < Date.parse(row.expires_at)
      && Date.parse(row.expires_at) <= Date.parse(taskById.get(row.task_id)?.sla_due_at)
      && isHash(row.evidence_checksum)),
    "invalid_delegation", "Delegation is self-approved, self-delegated, unbounded or orphaned."),
    add(escalations.every((row) => {
      const task = taskById.get(row.task_id);
      return task
        && Date.parse(row.escalated_at) >= Date.parse(task.sla_due_at)
        && row.from_role_key !== row.to_role_key
        && isHash(row.evidence_checksum);
    }), "premature_escalation", "Escalation occurred before server SLA expiry or lacks a distinct target role."),
    add(tasks.every((task) => {
      const levels = escalations.filter((row) => row.task_id === task.id).map((row) => row.level).sort((a, b) => a - b);
      return levels.every((level, index) => level === index + 1);
    }), "escalation_sequence_gap", "Task escalation levels are not monotonic."),
    add(tasks.every((task) => {
      const rows = decisionsByTask.get(task.id) ?? [];
      if (task.status === "completed") return rows.some((row) => row.outcome === "approve") && isHash(task.source_outcome_checksum);
      if (task.status === "rejected") return rows.some((row) => row.outcome === "reject");
      if (task.status === "returned") return rows.some((row) => row.outcome === "return");
      return true;
    }), "terminal_state_drift", "Task terminal or returned state does not match its immutable decision/source receipt."),
    add(reconciliations.every((row) => row.source_task_count === tasks.length
      && row.inbox_task_count === tasks.length
      && row.assigned_task_count === assignmentTaskIds.size
      && row.decision_count === decisions.length
      && row.terminal_task_count === tasks.filter((task) => terminalStatuses.has(task.status)).length
      && row.overdue_task_count === tasks.filter((task) => !terminalStatuses.has(task.status) && Date.parse(task.sla_due_at) < Date.parse(dataset.metadata.as_of)).length),
    "reconciliation_control_drift", "Source, inbox, assignment, decision, terminal or SLA totals differ."),
    add(reconciliations.every((row) => row.control_count === 16
      && row.control_count === row.passed_control_count
      && row.blocking_item_count === 0
      && row.status === "passed"
      && isHash(row.report_checksum)),
    "reconciliation_control_drift", "Workflow reconciliation is blocked or does not pass every control."),
    add(auditReceipts.length > 0
      && auditReceipts.every((row) => (taskById.has(row.aggregate_id) || definitionById.has(row.aggregate_id))
        && isHash(row.actor_hash)
        && isHash(row.evidence_checksum)),
    "orphan_audit_receipt", "Workflow audit receipt is orphaned or lacks immutable actor/evidence hashes."),
  ];

  const evidenceRows = allRows.length;
  const passedChecks = checks.filter(Boolean).length;
  return {
    report_version: "unified-workflow-center-v1",
    generated_from: "sanitized_workflow_center_fixture",
    summary: {
      evidence_rows: evidenceRows,
      definitions: definitions.length,
      tasks: tasks.length,
      assignments: assignments.length,
      decisions: decisions.length,
      delegations: delegations.length,
      escalations: escalations.length,
      reconciliation_runs: reconciliations.length,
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
  if (!fixturePath) throw new Error("Usage: node reconcile_workflow_center.mjs <fixture.json>");
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileWorkflowCenter(fixture), null, 2)}\n`);
}
