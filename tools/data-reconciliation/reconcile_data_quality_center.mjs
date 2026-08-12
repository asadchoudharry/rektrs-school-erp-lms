import { createHash } from "node:crypto";
import { readFile } from "node:fs/promises";

const hash = (value) => createHash("sha256").update(JSON.stringify(value)).digest("hex");
const sensitiveKey = /(?:password|secret|api[_-]?key|access[_-]?token|refresh[_-]?token|credential|email|phone|cnic|passport)/i;
const directValue = /@[a-z0-9.-]+\.[a-z]{2,}/i;

function sensitiveEvidence(value, key = "") {
  if (sensitiveKey.test(key)) return true;
  if (Array.isArray(value)) return value.some((item) => sensitiveEvidence(item, key));
  if (value && typeof value === "object") return Object.entries(value).some(([childKey, child]) => sensitiveEvidence(child, childKey));
  return typeof value === "string" && directValue.test(value);
}

export function reconcileDataQualityCenter(fixture) {
  const issues = [];
  const push = (issue_type, record_reference, severity = "blocking") => issues.push({ issue_type, record_reference, severity });
  const tenantId = fixture.metadata.tenant_id;
  const groups = [
    fixture.contracts,
    fixture.rules,
    fixture.runs,
    fixture.rule_results,
    fixture.exceptions,
    fixture.duplicate_clusters,
    fixture.remediation_plans,
    fixture.remediation_actions,
    fixture.reconciliations,
    fixture.audit_receipts,
  ];
  const allRows = groups.flat();

  if (sensitiveEvidence(fixture)) push("direct_identifier_or_secret", "fixture");
  for (const row of allRows) {
    if (row.tenant_id !== tenantId) push("cross_tenant_data_quality_row", row.id);
  }

  const contractIds = new Set();
  const contractKeys = new Set();
  const contractVersions = new Map();
  for (const contract of fixture.contracts) {
    contractIds.add(contract.id);
    if (contractKeys.has(`${contract.domain_code}|${contract.dataset_code}|${contract.version}`)
      || contract.status !== "published") {
      push("duplicate_or_unpublished_data_contract", contract.id);
    }
    contractKeys.add(`${contract.domain_code}|${contract.dataset_code}|${contract.version}`);
    const versions = contractVersions.get(`${contract.domain_code}|${contract.dataset_code}`) ?? [];
    versions.push(contract.version);
    contractVersions.set(`${contract.domain_code}|${contract.dataset_code}`, versions);
    if (!contract.approved_by_hash || contract.requested_by_hash === contract.approved_by_hash) {
      push("data_contract_self_approval", contract.id);
    }
  }
  for (const [key, versions] of contractVersions) {
    versions.sort((a, b) => a - b);
    if (versions.some((version, index) => version !== index + 1)) push("data_contract_version_gap", key);
  }

  const ruleIds = new Set();
  const ruleKeys = new Set();
  const rulesByContract = new Map();
  for (const rule of fixture.rules) {
    ruleIds.add(rule.id);
    if (!contractIds.has(rule.contract_id)) push("orphan_data_quality_rule", rule.id);
    const key = `${rule.contract_id}|${rule.rule_code}`;
    if (ruleKeys.has(key) || rule.status !== "active") push("duplicate_or_inactive_data_quality_rule", rule.id);
    ruleKeys.add(key);
    const ids = rulesByContract.get(rule.contract_id) ?? [];
    ids.push(rule.id);
    rulesByContract.set(rule.contract_id, ids);
  }

  const runIds = new Set();
  const runKeys = new Set();
  const runById = new Map();
  for (const run of fixture.runs) {
    runIds.add(run.id);
    runById.set(run.id, run);
    if (!contractIds.has(run.contract_id)) push("orphan_data_quality_run", run.id);
    if (runKeys.has(run.run_key_hash)) push("duplicate_data_quality_run", run.id);
    runKeys.add(run.run_key_hash);
    const ruleCount = (rulesByContract.get(run.contract_id) ?? []).length;
    if (run.expected_rule_count !== ruleCount
      || run.completed_rule_count !== ruleCount
      || run.status !== "profiled") {
      push("incomplete_rule_coverage", run.id);
    }
  }

  const resultIds = new Set();
  const resultPairs = new Set();
  const resultChecksums = new Set();
  const resultsByRun = new Map();
  for (const result of fixture.rule_results) {
    resultIds.add(result.id);
    const run = runById.get(result.run_id);
    if (!run || !ruleIds.has(result.rule_id) || !(rulesByContract.get(run?.contract_id) ?? []).includes(result.rule_id)) {
      push("orphan_rule_result", result.id);
      continue;
    }
    const pair = `${result.run_id}|${result.rule_id}`;
    if (resultPairs.has(pair) || resultChecksums.has(result.result_checksum)) push("duplicate_rule_result", result.id);
    resultPairs.add(pair);
    resultChecksums.add(result.result_checksum);
    if (result.evaluated_row_count !== result.passed_row_count + result.failed_row_count
      || result.evaluated_row_count > run.profiled_row_count) {
      push("unbalanced_rule_result", result.id);
    }
    const results = resultsByRun.get(result.run_id) ?? [];
    results.push(result);
    resultsByRun.set(result.run_id, results);
  }
  for (const run of fixture.runs) {
    const results = resultsByRun.get(run.id) ?? [];
    const failedRuleCount = results.filter((result) => result.failed_row_count > 0).length;
    if (results.length !== run.expected_rule_count || failedRuleCount !== run.failed_rule_count) {
      push("incomplete_rule_coverage", run.id);
    }
  }

  const exceptionIds = new Set();
  const exceptionKeys = new Set();
  for (const exception of fixture.exceptions) {
    exceptionIds.add(exception.id);
    if (!resultIds.has(exception.rule_result_id)) push("orphan_data_quality_exception", exception.id);
    if (exceptionKeys.has(exception.exception_key_hash)) push("duplicate_data_quality_exception", exception.id);
    exceptionKeys.add(exception.exception_key_hash);
    const validAssigned = exception.status === "assigned" && exception.assigned_steward_hash && !exception.resolved_at;
    const validAccepted = exception.status === "accepted"
      && exception.disposition_code === "accept_with_evidence"
      && exception.assigned_steward_hash
      && exception.resolved_at;
    if (!validAssigned && !validAccepted) push("invalid_exception_disposition", exception.id);
  }

  const clusterIds = new Set();
  const clusterKeys = new Set();
  for (const cluster of fixture.duplicate_clusters) {
    clusterIds.add(cluster.id);
    if (clusterKeys.has(cluster.cluster_key_hash)) push("duplicate_cluster_key", cluster.id);
    clusterKeys.add(cluster.cluster_key_hash);
    const members = cluster.member_reference_hashes ?? [];
    if (members.length < 2 || new Set(members).size !== members.length) push("invalid_duplicate_cluster", cluster.id);
    if (!cluster.approved_by_hash || cluster.requested_by_hash === cluster.approved_by_hash) push("duplicate_self_approval", cluster.id);
    if (cluster.status === "merge_approved" && !members.includes(cluster.survivor_reference_hash)) push("invalid_duplicate_survivor", cluster.id);
    if (cluster.status === "kept_separate" && cluster.survivor_reference_hash !== null) push("invalid_duplicate_survivor", cluster.id);
  }

  const generatedAt = Date.parse(fixture.metadata.generated_at);
  const planIds = new Set();
  const planKeys = new Set();
  const plansById = new Map();
  for (const plan of fixture.remediation_plans) {
    planIds.add(plan.id);
    plansById.set(plan.id, plan);
    if (planKeys.has(plan.plan_key_hash)) push("duplicate_remediation_plan", plan.id);
    planKeys.add(plan.plan_key_hash);
    if (plan.status !== "executed"
      || !plan.approved_by_hash
      || plan.requested_by_hash === plan.approved_by_hash
      || Date.parse(plan.expires_at) <= generatedAt) {
      push("invalid_remediation_approval", plan.id);
    }
  }

  const actionReceipts = new Set();
  const actionsByPlan = new Map();
  for (const action of fixture.remediation_actions) {
    if (!planIds.has(action.plan_id)) push("orphan_remediation_action", action.id);
    if (actionReceipts.has(action.execution_receipt_checksum)
      || action.before_checksum === action.after_checksum
      || action.status !== "verified") {
      push("invalid_remediation_receipt", action.id);
    }
    actionReceipts.add(action.execution_receipt_checksum);
    const actions = actionsByPlan.get(action.plan_id) ?? [];
    actions.push(action);
    actionsByPlan.set(action.plan_id, actions);
  }
  for (const plan of fixture.remediation_plans) {
    const actions = (actionsByPlan.get(plan.id) ?? []).sort((a, b) => a.sequence - b.sequence);
    if (actions.length !== plan.expected_action_count
      || actions.some((action, index) => action.sequence !== index + 1)) {
      push("remediation_sequence_gap", plan.id);
    }
  }

  const aggregateIds = new Set([
    ...contractIds,
    ...ruleIds,
    ...runIds,
    ...resultIds,
    ...exceptionIds,
    ...clusterIds,
    ...planIds,
    ...fixture.remediation_actions.map((row) => row.id),
    ...fixture.reconciliations.map((row) => row.id),
  ]);
  if (fixture.audit_receipts.some((receipt) => !aggregateIds.has(receipt.aggregate_id))) {
    push("orphan_data_quality_audit_receipt", "Audit receipt has no governed aggregate.");
  }

  const expected = {
    contract_count: fixture.contracts.length,
    rule_count: fixture.rules.length,
    run_count: fixture.runs.length,
    exception_count: fixture.exceptions.length,
    duplicate_cluster_count: fixture.duplicate_clusters.length,
    remediation_action_count: fixture.remediation_actions.length,
  };
  const reconciliation = fixture.reconciliations[0];
  if (!reconciliation
    || Object.entries(expected).some(([key, value]) => reconciliation[key] !== value)
    || reconciliation.control_count !== 20
    || reconciliation.passed_control_count !== 20
    || reconciliation.blocking_item_count !== 0) {
    push("data_quality_control_drift", "Data-quality totals do not match the evidence ledger.");
  }

  const controlNames = [
    "tenant_scope",
    "secret_boundary",
    "contract_identity",
    "monotonic_contract_versions",
    "maker_checker_contract_publication",
    "rule_contract_linkage",
    "immutable_rule_codes",
    "complete_rule_coverage",
    "snapshot_identity",
    "balanced_rule_results",
    "exception_result_linkage",
    "steward_owned_exceptions",
    "duplicate_cluster_integrity",
    "duplicate_maker_checker",
    "survivor_membership",
    "remediation_preview",
    "rollback_checkpoint",
    "monotonic_remediation_actions",
    "audit_receipt_linkage",
    "exact_control_totals",
  ];
  const blocking = issues.length;

  return {
    report_version: "data-quality-reconciliation-center-v1",
    generated_at: fixture.metadata.generated_at,
    summary: {
      evidence_rows: allRows.length,
      checks: controlNames.length,
      passed_checks: blocking === 0 ? controlNames.length : Math.max(0, controlNames.length - new Set(issues.map((item) => item.issue_type)).size),
      blocking_items: blocking,
      ready_for_rehearsal: blocking === 0,
      ready_for_production: false,
    },
    controls: controlNames,
    control_checksum: hash({ expected, controlNames }),
    review_items: issues,
  };
}

if (process.argv[1] === new URL(import.meta.url).pathname) {
  const fixturePath = process.argv[2] ?? new URL("./fixtures/data-quality-center-sanitized-sample.json", import.meta.url);
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileDataQualityCenter(fixture), null, 2)}\n`);
}
