import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const collections = [
  "migration_waves",
  "control_totals",
  "evidence_runs",
  "restore_drills",
  "uat_signoffs",
  "release_candidates",
  "cutover_plans",
  "cutover_steps",
  "rollback_triggers",
  "release_decisions",
];
const hashPattern = /^[a-f0-9]{64}$/;
const directKey = /(?:^|_)(?:name|email|phone|mobile|address|cnic|national_id|passport|access_token|refresh_token|token|secret)(?:$|_)/i;
const requiredWaveKeys = ["control_identity", "academic_sis", "financial_operations", "learning_engagement", "intelligence_mobile"];
const requiredEvidenceTypes = ["cross_tenant_security", "runtime_acceptance", "performance", "accessibility", "provider_resilience"];
const requiredUatCohorts = ["institution_administrator", "teacher_examination", "finance_admissions", "student_guardian"];
const requiredStepTypes = ["configuration_freeze", "final_backup", "delta_migration", "read_only_validation", "traffic_switch", "stabilization"];
const immediateRollbackSignals = new Set(["tenant_isolation_breach", "ledger_control_drift", "critical_auth_or_payment_failure"]);

function canonicalJson(value) {
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(",")}]`;
  if (value !== null && typeof value === "object") {
    return `{${Object.entries(value)
      .sort(([left], [right]) => left.localeCompare(right))
      .map(([key, child]) => `${JSON.stringify(key)}:${canonicalJson(child)}`)
      .join(",")}}`;
  }
  return JSON.stringify(value);
}

function directContent(value, path = "$", matches = []) {
  if (Array.isArray(value)) value.forEach((child, index) => directContent(child, `${path}[${index}]`, matches));
  else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (directKey.test(key) && !key.endsWith("_hash") && !key.endsWith("_checksum")) matches.push(childPath);
      directContent(child, childPath, matches);
    }
  }
  return matches;
}

function duplicates(rows, key) {
  const seen = new Map();
  for (const row of rows) {
    const value = String(row[key] ?? "");
    if (!value) continue;
    seen.set(value, [...(seen.get(value) ?? []), String(row.id ?? "")]);
  }
  return [...seen.entries()].filter(([, ids]) => ids.length > 1);
}

export function reconcileReleaseReadiness(
  source,
  {
    sourceName = "smart-school-phase-10-sanitized",
    sanitizedAt = "2026-07-29T00:00:00Z",
  } = {},
) {
  for (const collection of collections) {
    if (!Array.isArray(source[collection])) throw new Error(`Missing required sanitized collection: ${collection}`);
  }

  const forbidden = directContent(source);
  if (forbidden.length > 0) {
    throw new Error(`Direct identifiers or raw credentials are forbidden: ${forbidden.join(", ")}`);
  }

  const checks = [];
  const reviewItems = [];
  const addCheck = (name, invalid, issueType) => {
    invalid.forEach((row) => reviewItems.push({
      severity: "blocking",
      issue_type: issueType,
      source_table: "release_readiness",
      source_id: String(row.id ?? row.key ?? "unknown"),
    }));
    checks.push({ name, status: invalid.length === 0 ? "passed" : "blocked", blocked_rows: invalid.length });
  };

  const identityDuplicates = collections.flatMap((collection) => duplicates(source[collection], "key"));
  addCheck("Replay-safe release evidence identities", identityDuplicates.map(([key]) => ({ id: key })), "duplicate_release_evidence_identity");

  const waveKeys = new Set(source.migration_waves.map((row) => row.key));
  const invalidWaves = source.migration_waves.filter((row, index) =>
    row.sequence !== index + 1
    || row.key !== requiredWaveKeys[index]
    || !hashPattern.test(String(row.source_checksum))
    || !hashPattern.test(String(row.target_checksum))
    || !hashPattern.test(String(row.rollback_checkpoint_checksum))
    || row.status !== "source_reconciled",
  );
  if (source.migration_waves.length !== requiredWaveKeys.length) invalidWaves.push({ id: "wave_register" });
  addCheck("Five ordered reversible migration waves", invalidWaves, "invalid_migration_wave");

  const invalidTotals = source.control_totals.filter((row) =>
    !waveKeys.has(row.wave_key)
    || !["row_count", "money_minor_units", "relationship_count", "event_count"].includes(row.control_type)
    || !Number.isSafeInteger(row.source_value)
    || row.source_value !== row.target_value
    || !hashPattern.test(String(row.evidence_checksum)),
  );
  if (source.control_totals.length !== 15) invalidTotals.push({ id: "control_total_count" });
  addCheck("Exact integer control totals", invalidTotals, "release_control_total_drift");

  const orphanControls = source.control_totals.filter((row) => !waveKeys.has(row.wave_key));
  addCheck("No orphaned migration evidence", orphanControls, "orphaned_release_evidence");

  const evidenceTypes = new Set(source.evidence_runs.map((row) => row.evidence_type));
  const invalidEvidence = source.evidence_runs.filter((row) =>
    !requiredEvidenceTypes.includes(row.evidence_type)
    || !["source_contract", "runtime_pending", "passed", "blocked"].includes(row.status)
    || !hashPattern.test(String(row.result_checksum))
    || !Number.isSafeInteger(row.scenario_count)
    || row.scenario_count < 1
    || row.passed_scenario_count > row.scenario_count,
  );
  if (requiredEvidenceTypes.some((type) => !evidenceTypes.has(type))) invalidEvidence.push({ id: "evidence_coverage" });
  addCheck("Required hardening evidence coverage", invalidEvidence, "incomplete_release_evidence_coverage");

  const crossTenantFailures = source.evidence_runs.filter((row) =>
    row.evidence_type === "cross_tenant_security" && row.foreign_tenant_access_count !== 0,
  );
  addCheck("Zero foreign-tenant access tolerance", crossTenantFailures, "foreign_tenant_access_detected");

  const invalidPerformance = source.evidence_runs.filter((row) =>
    row.evidence_type === "performance"
    && row.status === "passed"
    && (!Number.isSafeInteger(row.p95_latency_ms) || row.p95_latency_ms > 400),
  );
  addCheck("Performance evidence respects the p95 target", invalidPerformance, "release_performance_target_failed");

  const invalidRestores = source.restore_drills.filter((row) =>
    !hashPattern.test(String(row.backup_checksum))
    || !hashPattern.test(String(row.verification_checksum))
    || !hashPattern.test(String(row.executed_by_hash))
    || !hashPattern.test(String(row.verified_by_hash))
    || row.executed_by_hash === row.verified_by_hash
    || (row.status === "passed" && (
      row.measured_rpo_seconds > 900
      || row.measured_rto_seconds > 7200
      || row.control_totals_match !== true
    ))
    || !["source_contract", "runtime_pending", "passed", "blocked"].includes(row.status),
  );
  addCheck("Maker-checker restore evidence and RPO/RTO bounds", invalidRestores, "invalid_restore_drill_evidence");

  const cohortSet = new Set(source.uat_signoffs.map((row) => row.cohort));
  const invalidUat = source.uat_signoffs.filter((row) =>
    !requiredUatCohorts.includes(row.cohort)
    || !Number.isSafeInteger(row.journey_count)
    || row.journey_count < 1
    || row.passed_journey_count > row.journey_count
    || !hashPattern.test(String(row.evidence_checksum))
    || !hashPattern.test(String(row.actor_hash))
    || (row.status === "signed" && (row.passed_journey_count !== row.journey_count || row.blocking_defect_count !== 0))
    || !["source_contract", "pending", "signed", "blocked"].includes(row.status),
  );
  if (requiredUatCohorts.some((cohort) => !cohortSet.has(cohort))) invalidUat.push({ id: "uat_coverage" });
  addCheck("Four role-cohort UAT contracts", invalidUat, "invalid_uat_signoff");

  const invalidCandidates = source.release_candidates.filter((row) =>
    ![row.source_checksum, row.artifact_checksum, row.sbom_checksum, row.provenance_checksum, row.evidence_manifest_checksum].every((value) => hashPattern.test(String(value)))
    || !hashPattern.test(String(row.prepared_by_hash))
    || !["quarantined", "evidence_ready", "approved", "blocked"].includes(row.status)
    || (row.status === "approved" && (!hashPattern.test(String(row.approved_by_hash)) || row.approved_by_hash === row.prepared_by_hash)),
  );
  addCheck("Checksummed release candidates and approval separation", invalidCandidates, "unsafe_release_candidate");

  const candidateKeys = new Set(source.release_candidates.map((row) => row.key));
  const invalidPlans = source.cutover_plans.filter((row) =>
    !candidateKeys.has(row.candidate_key)
    || !hashPattern.test(String(row.pre_cutover_checkpoint_checksum))
    || !hashPattern.test(String(row.rollback_plan_checksum))
    || row.read_only_window_minutes < 5
    || row.read_only_window_minutes > 240
    || !["source_contract", "source_pending", "dry_run_ready", "approved", "completed", "rolled_back"].includes(row.status),
  );
  addCheck("Bounded cutover plans with rollback checkpoints", invalidPlans, "invalid_cutover_plan");

  const planKeys = new Set(source.cutover_plans.map((row) => row.key));
  const invalidSteps = source.cutover_steps.filter((row) =>
    !planKeys.has(row.plan_key)
    || !requiredStepTypes.includes(row.step_type)
    || !hashPattern.test(String(row.command_checksum))
    || !Number.isSafeInteger(row.sequence)
    || row.sequence < 1,
  );
  for (const plan of source.cutover_plans.filter((row) => row.status !== "source_pending")) {
    const steps = source.cutover_steps.filter((row) => row.plan_key === plan.key);
    if (requiredStepTypes.some((type) => !steps.some((row) => row.step_type === type))) invalidSteps.push({ id: `${plan.key}:steps` });
  }
  addCheck("Complete ordered cutover sequence", invalidSteps, "incomplete_cutover_sequence");

  const invalidTriggers = source.rollback_triggers.filter((row) =>
    !planKeys.has(row.plan_key)
    || !["immediate", "decision_bridge"].includes(row.action)
    || (immediateRollbackSignals.has(row.signal) && row.action !== "immediate")
    || !hashPattern.test(String(row.evidence_checksum)),
  );
  if ([...immediateRollbackSignals].some((signal) => !source.rollback_triggers.some((row) => row.signal === signal))) invalidTriggers.push({ id: "rollback_trigger_coverage" });
  addCheck("Automatic critical rollback triggers", invalidTriggers, "unsafe_rollback_trigger");

  const actorSeparationFailures = [
    ...source.restore_drills.filter((row) => row.executed_by_hash === row.verified_by_hash),
    ...source.release_candidates.filter((row) => row.approved_by_hash && row.prepared_by_hash === row.approved_by_hash),
    ...source.release_decisions.filter((row) => {
      const candidate = source.release_candidates.find((candidateRow) => candidateRow.key === row.candidate_key);
      return candidate && candidate.prepared_by_hash === row.decided_by_hash;
    }),
  ];
  addCheck("Preparation, verification and decision actor separation", actorSeparationFailures, "release_actor_separation_failed");

  const productionEvidencePassed = requiredEvidenceTypes.every((type) =>
    source.evidence_runs.some((row) => row.evidence_type === type && row.environment === "production_like" && row.status === "passed"),
  );
  const productionRestorePassed = source.restore_drills.some((row) => row.environment === "production_like" && row.status === "passed");
  const productionUatSigned = requiredUatCohorts.every((cohort) =>
    source.uat_signoffs.some((row) => row.cohort === cohort && row.status === "signed"),
  );
  const invalidDecisionEvidence = source.release_decisions.filter((row) =>
    !candidateKeys.has(row.candidate_key)
    || !planKeys.has(row.plan_key)
    || !["go", "no_go"].includes(row.decision)
    || !hashPattern.test(String(row.evidence_checksum))
    || !hashPattern.test(String(row.decided_by_hash)),
  );
  const falseClaims = source.release_decisions.filter((row) =>
    row.decision === "go" && (!productionEvidencePassed || !productionRestorePassed || !productionUatSigned),
  );
  addCheck(
    "Checksummed fail-closed production decision",
    [...invalidDecisionEvidence, ...falseClaims],
    falseClaims.length > 0 ? "false_production_readiness_claim" : "invalid_release_decision",
  );

  const sourceChecksum = createHash("sha256").update(canonicalJson(source)).digest("hex");
  const blockingItems = reviewItems.length;

  return {
    report_version: "phase-10-release-readiness-v1",
    source_name: sourceName,
    sanitized_at: sanitizedAt,
    source_checksum: sourceChecksum,
    summary: {
      source_rows: collections.reduce((sum, collection) => sum + source[collection].length, 0),
      checks: checks.length,
      passed_checks: checks.filter((check) => check.status === "passed").length,
      blocking_items: blockingItems,
      ready_for_rehearsal: blockingItems === 0,
      ready_for_production: blockingItems === 0
        && productionEvidencePassed
        && productionRestorePassed
        && productionUatSigned
        && source.release_decisions.some((row) => row.decision === "go"),
    },
    checks,
    review_items: reviewItems,
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath) throw new Error("Usage: node reconcile_release_readiness.mjs <sanitized-json> [report-json]");
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileReleaseReadiness(source);
  const output = `${JSON.stringify(report, null, 2)}\n`;
  if (outputPath) await writeFile(outputPath, output);
  else process.stdout.write(output);
  if (!report.summary.ready_for_rehearsal) process.exitCode = 2;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
