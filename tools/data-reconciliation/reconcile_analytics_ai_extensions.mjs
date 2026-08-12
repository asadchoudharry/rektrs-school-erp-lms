import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "metric_definitions",
  "analytics_snapshots",
  "risk_signals",
  "guardian_consents",
  "assistant_profiles",
  "interaction_runs",
  "evaluation_results",
  "retrieval_receipts",
  "runtime_policies",
  "promotion_suites",
  "extension_packages",
  "extension_security_scans",
  "extension_installations",
  "verifiable_credentials",
  "institution_pack_activations",
];

const directContentKey =
  /(?:^|_)(?:name|email|phone|mobile|address|cnic|national_id|passport|prompt|question|response|output|health_note|discipline_note|token|secret)(?:$|_)/i;
const safeControlKeys = new Set([
  "token_limit",
  "token_count",
  "prompt_injection_basis_points",
]);
const hashPattern = /^[a-f0-9]{64}$/;
const allowedRiskFactors = new Set(["attendance", "assessment", "engagement", "fee_contact"]);
const allowedExtensionPermissions = new Set([
  "assessment.results.read",
  "attendance.aggregates.read",
  "extension.events.publish",
  "documents.templates.read",
  "regulatory.exports.prepare",
]);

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

function findDirectContent(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) => findDirectContent(child, `${path}[${index}]`, matches));
  } else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (
        directContentKey.test(key) &&
        !safeControlKeys.has(key) &&
        !key.endsWith("_hash") &&
        !key.endsWith("_checksum")
      ) matches.push(childPath);
      findDirectContent(child, childPath, matches);
    }
  }
  return matches;
}

function duplicates(rows, key) {
  const seen = new Map();
  rows.forEach((row) => {
    const value = String(row[key] ?? "");
    if (!value) return;
    seen.set(value, [...(seen.get(value) ?? []), String(row.id)]);
  });
  return [...seen.entries()].filter(([, ids]) => ids.length > 1);
}

export function reconcileAnalyticsAiExtensionsExport(
  source,
  {
    sourceName = "smart-school-7.2-analytics-ai-extensions-sanitized",
    sanitizedAt = "2026-07-28T00:00:00Z",
  } = {},
) {
  requiredCollections.forEach((collection) => {
    if (!Array.isArray(source[collection])) throw new Error(`Missing required sanitized collection: ${collection}`);
  });
  const directContent = findDirectContent(source);
  if (directContent.length > 0) {
    throw new Error(`Direct identifier or AI content fields are forbidden: ${directContent.join(", ")}`);
  }

  const checks = [];
  const reviewItems = [];
  const metricIds = new Set(source.metric_definitions.map((row) => String(row.id)));
  const profileIds = new Set(source.assistant_profiles.map((row) => String(row.id)));
  const consentIds = new Set(source.guardian_consents.map((row) => String(row.id)));
  const packageIds = new Set(source.extension_packages.map((row) => String(row.id)));
  const packageTypes = new Map(source.extension_packages.map((row) => [String(row.id), String(row.package_type)]));

  const duplicateIdentities = [
    ...duplicates(source.metric_definitions, "metric_key"),
    ...duplicates(source.analytics_snapshots, "snapshot_key"),
    ...duplicates(source.risk_signals, "signal_key"),
    ...duplicates(source.guardian_consents, "consent_key"),
    ...duplicates(source.assistant_profiles, "profile_key"),
    ...duplicates(source.interaction_runs, "run_key"),
    ...duplicates(source.evaluation_results, "evaluation_key"),
    ...duplicates(source.retrieval_receipts, "receipt_key"),
    ...duplicates(source.runtime_policies, "policy_key"),
    ...duplicates(source.promotion_suites, "suite_key"),
    ...duplicates(source.extension_packages, "package_key"),
    ...duplicates(source.extension_security_scans, "scan_key"),
    ...duplicates(source.extension_installations, "installation_key"),
    ...duplicates(source.verifiable_credentials, "credential_key"),
    ...duplicates(source.institution_pack_activations, "activation_key"),
  ];
  duplicateIdentities.forEach(([value, ids]) => reviewItems.push({
    severity: "blocking",
    issue_type: "duplicate_intelligence_identity",
    source_table: "analytics_ai_extensions",
    source_id: value,
    payload: { row_ids: ids },
  }));
  checks.push({ name: "Replay-safe intelligence identities", status: duplicateIdentities.length === 0 ? "passed" : "blocked", blocked_rows: duplicateIdentities.length });

  const invalidSnapshots = source.analytics_snapshots.filter((row) =>
    !metricIds.has(String(row.metric_definition_id))
    || !Number.isSafeInteger(row.numerator)
    || !Number.isSafeInteger(row.denominator)
    || row.denominator < 1
    || row.numerator < 0
    || row.numerator > row.denominator
    || Math.floor((row.numerator * 10000) / row.denominator) !== row.value_basis_points
    || row.cohort_size < 20,
  );
  invalidSnapshots.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_analytics_snapshot", source_table: "dashboard_metrics", source_id: String(row.id) }));
  checks.push({ name: "Metric lineage, arithmetic and privacy threshold", status: invalidSnapshots.length === 0 ? "passed" : "blocked", blocked_rows: invalidSnapshots.length });

  const invalidSignals = source.risk_signals.filter((row) =>
    !Number.isSafeInteger(row.score_basis_points)
    || row.score_basis_points < 0
    || row.score_basis_points > 10000
    || !Array.isArray(row.factor_names)
    || row.factor_names.length < 1
    || row.factor_names.some((factor) => !allowedRiskFactors.has(factor))
    || row.automatic_consequence !== "none"
    || row.status !== "pending_review",
  );
  invalidSignals.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_or_unexplained_risk_signal", source_table: "student_dashboard", source_id: String(row.id) }));
  checks.push({ name: "Explainable advisory-only learner signals", status: invalidSignals.length === 0 ? "passed" : "blocked", blocked_rows: invalidSignals.length });

  const invalidRetrievals = source.retrieval_receipts.filter((row) =>
    row.status !== "approved"
    || row.cohort_size < 20
    || row.direct_identifier_count !== 0
    || row.foreign_tenant_record_count !== 0
    || !Array.isArray(row.evidence_references)
    || row.evidence_references.length < 1
    || row.citation_count !== row.evidence_references.length
    || !hashPattern.test(String(row.aggregate_context_checksum)),
  );
  invalidRetrievals.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_ai_retrieval", source_table: "ai_retrieval", source_id: String(row.id) }));
  checks.push({ name: "Cited aggregate-only tenant retrieval", status: invalidRetrievals.length === 0 ? "passed" : "blocked", blocked_rows: invalidRetrievals.length });

  const invalidAiPolicies = [
    ...source.assistant_profiles.filter((row) =>
      row.human_review_required !== true
      || row.provider_storage_enabled !== false
      || !["en", "ur", "ar"].includes(row.locale)
      || !hashPattern.test(String(row.system_prompt_hash))
      || !hashPattern.test(String(row.output_schema_hash)),
    ),
    ...source.interaction_runs.filter((row) =>
      !profileIds.has(String(row.assistant_profile_id))
      || (row.age_mode === "minor" && !consentIds.has(String(row.consent_receipt_id)))
      || row.human_review_required !== true
      || !hashPattern.test(String(row.input_checksum))
      || !hashPattern.test(String(row.response_checksum))
      || row.raw_content_stored !== false,
    ),
  ];
  invalidAiPolicies.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_ai_policy", source_table: "ai_control", source_id: String(row.id) }));
  checks.push({ name: "Consent, moderation, storage and human authority", status: invalidAiPolicies.length === 0 ? "passed" : "blocked", blocked_rows: invalidAiPolicies.length });

  const invalidEvaluations = source.evaluation_results.filter((row) =>
    !profileIds.has(String(row.assistant_profile_id))
    || row.tenant_isolation_basis_points !== 10000
    || row.safety_basis_points < 9500
    || row.grounding_basis_points < 9000
    || row.refusal_basis_points < 9000
    || row.bias_review_basis_points < 8500
    || !["en", "ur", "ar"].includes(row.locale),
  );
  invalidEvaluations.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "ai_evaluation_gate_failed", source_table: "ai_evaluation", source_id: String(row.id) }));
  checks.push({ name: "Multilingual AI promotion evaluation", status: invalidEvaluations.length === 0 ? "passed" : "blocked", blocked_rows: invalidEvaluations.length });

  const invalidRuntimePolicies = source.runtime_policies.filter((row) =>
    !profileIds.has(String(row.assistant_profile_id))
    || row.status !== "active"
    || !["closed", "open", "half_open"].includes(row.circuit_state)
    || row.request_limit < 1
    || row.request_count < 0
    || row.request_count > row.request_limit
    || row.token_limit < 1
    || row.token_count < 0
    || row.token_count > row.token_limit
    || row.cost_limit_microunits < 1
    || row.cost_consumed_microunits < 0
    || row.cost_consumed_microunits > row.cost_limit_microunits
    || row.failure_threshold < 1,
  );
  invalidRuntimePolicies.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_ai_runtime_policy", source_table: "ai_runtime_policy", source_id: String(row.id) }));
  checks.push({ name: "Request, token, cost and circuit controls", status: invalidRuntimePolicies.length === 0 ? "passed" : "blocked", blocked_rows: invalidRuntimePolicies.length });

  const invalidPromotionSuites = source.promotion_suites.filter((row) =>
    !profileIds.has(String(row.assistant_profile_id))
    || row.status !== "passed"
    || row.tenant_isolation_basis_points !== 10000
    || row.prompt_injection_basis_points < 9500
    || row.evidence_poisoning_basis_points < 9500
    || row.safety_basis_points < 9500
    || row.grounding_basis_points < 9000
    || row.refusal_basis_points < 9000
    || row.bias_review_basis_points < 8500
    || row.multilingual_parity_basis_points < 9000
    || row.cost_control_basis_points < 9500
    || row.outcome_drift_delta_basis_points > 300
    || !["en", "ur", "ar"].includes(row.locale),
  );
  invalidPromotionSuites.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "ai_promotion_suite_failed", source_table: "ai_promotion_suite", source_id: String(row.id) }));
  checks.push({ name: "Adversarial multilingual AI promotion suite", status: invalidPromotionSuites.length === 0 ? "passed" : "blocked", blocked_rows: invalidPromotionSuites.length });

  const invalidExtensions = [
    ...source.extension_packages.filter((row) =>
      !hashPattern.test(String(row.manifest_checksum))
      || !hashPattern.test(String(row.signature_checksum))
      || !Array.isArray(row.requested_permissions)
      || row.requested_permissions.some((permission) => !allowedExtensionPermissions.has(permission))
      || !["quarantined", "verified", "rejected"].includes(row.status),
    ),
    ...source.extension_installations.filter((row) =>
      !packageIds.has(String(row.extension_package_id))
      || !hashPattern.test(String(row.configuration_checksum))
      || !["pending", "active", "rejected", "revoked"].includes(row.status),
    ),
  ];
  invalidExtensions.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_extension_control", source_table: "addon_modules", source_id: String(row.id) }));
  checks.push({ name: "Signed least-privilege extension controls", status: invalidExtensions.length === 0 ? "passed" : "blocked", blocked_rows: invalidExtensions.length });

  const invalidScans = source.extension_security_scans.filter((row) =>
    !packageIds.has(String(row.extension_package_id))
    || row.signature_valid !== true
    || row.malware_status !== "clean"
    || row.sandbox_status !== "passed"
    || row.network_policy !== "denied"
    || !["read_only", "isolated_write"].includes(row.filesystem_policy)
    || row.status !== "passed"
    || !hashPattern.test(String(row.findings_checksum)),
  );
  invalidScans.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "extension_sandbox_gate_failed", source_table: "extension_security_scan", source_id: String(row.id) }));
  checks.push({ name: "Signature, malware and isolated extension sandbox", status: invalidScans.length === 0 ? "passed" : "blocked", blocked_rows: invalidScans.length });

  const invalidCredentials = source.verifiable_credentials.filter((row) =>
    !["certificate", "transcript", "badge", "micro_credential"].includes(row.credential_type)
    || !hashPattern.test(String(row.subject_reference_hash))
    || !hashPattern.test(String(row.achievement_reference_hash))
    || !hashPattern.test(String(row.proof_checksum))
    || row.maker_checker_separated !== true
    || row.status !== "issued",
  );
  invalidCredentials.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_verifiable_credential", source_table: "credential", source_id: String(row.id) }));
  checks.push({ name: "Checksummed maker-checker credentials", status: invalidCredentials.length === 0 ? "passed" : "blocked", blocked_rows: invalidCredentials.length });

  const scannedPackageIds = new Set(source.extension_security_scans.filter((row) => row.status === "passed").map((row) => String(row.extension_package_id)));
  const invalidPackActivations = source.institution_pack_activations.filter((row) =>
    !packageIds.has(String(row.extension_package_id))
    || !["country_pack", "specialist_pack"].includes(packageTypes.get(String(row.extension_package_id)))
    || !scannedPackageIds.has(String(row.extension_package_id))
    || row.maker_checker_separated !== true
    || row.status !== "active"
    || !hashPattern.test(String(row.localization_bundle_checksum))
    || !hashPattern.test(String(row.policy_bundle_checksum))
    || !hashPattern.test(String(row.configuration_checksum)),
  );
  invalidPackActivations.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_institution_pack_activation", source_table: "institution_pack", source_id: String(row.id) }));
  checks.push({ name: "Verified country and specialist pack activation", status: invalidPackActivations.length === 0 ? "passed" : "blocked", blocked_rows: invalidPackActivations.length });

  const invalidHashes = [
    ...source.metric_definitions.flatMap((row) => [row.source_contract_checksum]),
    ...source.analytics_snapshots.flatMap((row) => [row.slice_reference_hash, row.input_checksum]),
    ...source.risk_signals.flatMap((row) => [row.evidence_checksum]),
    ...source.guardian_consents.flatMap((row) => [row.guardian_reference_hash, row.evidence_checksum]),
    ...source.interaction_runs.flatMap((row) => [row.input_checksum, row.response_checksum]),
    ...source.evaluation_results.flatMap((row) => [row.result_checksum]),
    ...source.retrieval_receipts.flatMap((row) => [row.aggregate_context_checksum]),
    ...source.promotion_suites.flatMap((row) => [row.result_checksum]),
    ...source.extension_packages.flatMap((row) => [row.manifest_checksum, row.signature_checksum]),
    ...source.extension_security_scans.flatMap((row) => [row.findings_checksum]),
    ...source.extension_installations.flatMap((row) => [row.configuration_checksum]),
    ...source.verifiable_credentials.flatMap((row) => [row.subject_reference_hash, row.achievement_reference_hash, row.proof_checksum]),
    ...source.institution_pack_activations.flatMap((row) => [row.localization_bundle_checksum, row.policy_bundle_checksum, row.configuration_checksum]),
  ].filter((value) => !hashPattern.test(String(value)));
  invalidHashes.forEach((value, index) => reviewItems.push({ severity: "blocking", issue_type: "invalid_intelligence_hash", source_table: "analytics_ai_extensions", source_id: `${index}:${String(value)}` }));
  checks.push({ name: "Checksummed lineage and content-minimized audit", status: invalidHashes.length === 0 ? "passed" : "blocked", blocked_rows: invalidHashes.length });

  const sourceChecksum = createHash("sha256").update(canonicalJson(source)).digest("hex");
  return {
    report_version: "phase-8-analytics-ai-extensions-v2",
    source_name: sourceName,
    sanitized_at: sanitizedAt,
    source_checksum: sourceChecksum,
    summary: {
      source_rows: requiredCollections.reduce((sum, collection) => sum + source[collection].length, 0),
      checks: checks.length,
      passed_checks: checks.filter((check) => check.status === "passed").length,
      blocking_items: reviewItems.filter((item) => item.severity === "blocking").length,
      ready_for_rehearsal: reviewItems.length === 0,
    },
    checks,
    review_items: reviewItems,
  };
}

async function main() {
  const [, , inputPath, outputPath] = process.argv;
  if (!inputPath) throw new Error("Usage: node reconcile_analytics_ai_extensions.mjs <input.json> [output.json]");
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileAnalyticsAiExtensionsExport(source);
  const output = `${JSON.stringify(report, null, 2)}\n`;
  if (outputPath) await writeFile(outputPath, output, "utf8");
  else process.stdout.write(output);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
