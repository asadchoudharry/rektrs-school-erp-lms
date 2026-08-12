const collections = [
  "retention_policies",
  "legal_holds",
  "subject_requests",
  "export_jobs",
  "offboarding_requests",
  "destruction_receipts",
  "audit_receipts",
  "reconciliation_runs",
];

const forbiddenKeyPattern = /(^|_)(email|phone|password|secret|token|raw|payload|ip_address|device_id|user_id)($|_)/i;
const hashKeyPattern = /(_checksum|_hash)$/;
const allowedRegions = new Set(["pk", "ksa", "uae", "eu", "uk", "us"]);
const allowedDatasets = new Set([
  "identity",
  "academics",
  "finance",
  "learning",
  "communications",
  "operations",
  "analytics",
  "audit",
]);

function walk(value, visitor, path = []) {
  if (Array.isArray(value)) {
    value.forEach((item, index) => walk(item, visitor, [...path, index]));
    return;
  }
  if (!value || typeof value !== "object") return;
  for (const [key, child] of Object.entries(value)) {
    visitor({ key, value: child, path: [...path, key] });
    walk(child, visitor, [...path, key]);
  }
}

function finding(fixture, predicate) {
  const findings = [];
  walk(fixture, ({ key, value, path }) => {
    if (predicate(key, value)) findings.push(path.join("."));
  });
  return findings;
}

function addCheck(checks, reviewItems, control, passed, issueType, reference) {
  checks.push({ control, passed });
  if (!passed) reviewItems.push({ issue_type: issueType, reference, blocking: true });
}

export function reconcileTenantDataLifecycle(fixture) {
  const checks = [];
  const reviewItems = [];
  const tenantIds = new Set(fixture.tenants.map((tenant) => tenant.id));
  const rowCollections = collections.map((name) => fixture[name]);
  const generatedAt = new Date(fixture.generated_at);

  addCheck(
    checks,
    reviewItems,
    "tenant_reference_integrity",
    rowCollections.every((rows) => rows.every((row) => tenantIds.has(row.tenant_id))),
    "foreign_or_unknown_tenant",
    "tenant_id",
  );

  const directIdentifiers = finding(
    fixture,
    (key, value) => forbiddenKeyPattern.test(key) && value !== null && value !== "",
  );
  addCheck(
    checks,
    reviewItems,
    "direct_identifier_and_secret_absence",
    directIdentifiers.length === 0,
    "direct_identifier_or_secret",
    directIdentifiers[0] ?? "none",
  );

  addCheck(
    checks,
    reviewItems,
    "data_residency_allowlist",
    fixture.retention_policies.every((policy) => allowedRegions.has(policy.data_region)),
    "unsupported_data_region",
    "retention_policies",
  );

  const activeByTenant = new Map();
  const policyKeys = new Set();
  let policyVersionSafe = true;
  for (const policy of fixture.retention_policies) {
    const key = `${policy.tenant_id}:${policy.version}`;
    if (policyKeys.has(key)) policyVersionSafe = false;
    policyKeys.add(key);
    if (policy.status === "active") {
      activeByTenant.set(policy.tenant_id, (activeByTenant.get(policy.tenant_id) ?? 0) + 1);
    }
  }
  policyVersionSafe = policyVersionSafe
    && [...tenantIds].every((tenantId) => activeByTenant.get(tenantId) === 1);
  addCheck(
    checks,
    reviewItems,
    "retention_policy_version_and_activation",
    policyVersionSafe,
    "retention_policy_version_conflict",
    "retention_policies",
  );

  const retentionRulesSafe = fixture.retention_policies.every((policy) => {
    const entries = Object.entries(policy.retention_rules);
    return entries.length > 0
      && entries.every(([dataset, days]) =>
        allowedDatasets.has(dataset) && Number.isInteger(days) && days >= 1 && days <= 3650);
  });
  addCheck(
    checks,
    reviewItems,
    "bounded_retention_rules",
    retentionRulesSafe,
    "unsafe_retention_rule",
    "retention_policies",
  );

  addCheck(
    checks,
    reviewItems,
    "retention_policy_maker_checker",
    fixture.retention_policies.every((policy) =>
      policy.status === "pending_approval"
        || (policy.approved_by_hash && policy.requested_by_hash !== policy.approved_by_hash)),
    "retention_policy_self_approval",
    "retention_policies",
  );

  const holdIntegritySafe = fixture.legal_holds.every((hold) =>
    ["active", "released"].includes(hold.status)
      && (hold.status !== "released"
        || (hold.released_by_hash
          && hold.released_by_hash !== hold.placed_by_hash
          && hold.release_evidence_checksum
          && hold.released_at))
      && (!hold.expires_at || new Date(hold.expires_at) > new Date(hold.placed_at)));
  addCheck(
    checks,
    reviewItems,
    "legal_hold_scope_and_release",
    holdIntegritySafe,
    "invalid_legal_hold",
    "legal_holds",
  );

  const subjectRequestSafe = fixture.subject_requests.every((request) =>
    ["access", "correction", "erasure", "portability", "restriction"].includes(request.request_type)
      && new Date(request.received_at) < new Date(request.due_at)
      && new Date(request.due_at) >= generatedAt
      && (request.status !== "completed"
        || (request.disposition_code && request.disposition_checksum && request.completed_at)));
  addCheck(
    checks,
    reviewItems,
    "privacy_request_verification_and_deadline",
    subjectRequestSafe,
    "invalid_subject_request",
    "subject_requests",
  );

  const subjectRequestIds = new Set(fixture.subject_requests.map((request) => request.id));
  const exportSafe = fixture.export_jobs.every((job) =>
    job.dataset_scopes.length > 0
      && job.dataset_scopes.every((scope) => allowedDatasets.has(scope))
      && (!job.data_subject_request_id || subjectRequestIds.has(job.data_subject_request_id))
      && (job.status !== "approved_for_generation"
        && job.status !== "available"
        || (job.approved_by_hash && job.approved_by_hash !== job.requested_by_hash))
      && (job.status === "expired" || new Date(job.expires_at) > generatedAt)
      && (job.status !== "available" || (job.object_reference_hash && job.artifact_checksum)));
  addCheck(
    checks,
    reviewItems,
    "purpose_scope_expiry_and_export_approval",
    exportSafe,
    "unsafe_data_export",
    "export_jobs",
  );

  const activeHoldCounts = new Map();
  for (const hold of fixture.legal_holds.filter((row) => row.status === "active")) {
    activeHoldCounts.set(hold.tenant_id, (activeHoldCounts.get(hold.tenant_id) ?? 0) + 1);
  }
  const holdBlocksSafe = fixture.offboarding_requests.every((request) => {
    const count = activeHoldCounts.get(request.tenant_id) ?? 0;
    return Number(request.active_legal_hold_count) === count
      && (count === 0 || request.status === "blocked_by_hold");
  });
  addCheck(
    checks,
    reviewItems,
    "legal_hold_blocks_offboarding",
    holdBlocksSafe,
    "offboarding_ignored_legal_hold",
    "offboarding_requests",
  );

  const exportIds = new Set(
    fixture.export_jobs
      .filter((job) => ["approved_for_generation", "available"].includes(job.status))
      .map((job) => job.id),
  );
  const offboardingSafe = fixture.offboarding_requests.every((request) =>
    ["blocked_by_hold", "pending_approval", "approved_for_suspension", "destruction_in_progress"].includes(request.status)
      && (request.status === "blocked_by_hold"
        || (request.final_export_id && exportIds.has(request.final_export_id)))
      && (!["approved_for_suspension", "destruction_in_progress"].includes(request.status)
        || (request.approved_by_hash && request.approved_by_hash !== request.requested_by_hash)));
  addCheck(
    checks,
    reviewItems,
    "offboarding_reversible_maker_checker",
    offboardingSafe,
    "unsafe_offboarding_state",
    "offboarding_requests",
  );

  const offboardingIds = new Set(
    fixture.offboarding_requests
      .filter((request) => request.status === "destruction_in_progress")
      .map((request) => request.id),
  );
  const destructionSafe = fixture.destruction_receipts.every((receipt) =>
    offboardingIds.has(receipt.offboarding_request_id)
      && receipt.executed_by_hash !== receipt.verified_by_hash
      && Number(receipt.expected_key_count) === Number(receipt.destroyed_key_count)
      && Number(receipt.expected_object_count) === Number(receipt.destroyed_object_count)
      && Number(receipt.expected_record_count) === Number(receipt.destroyed_record_count)
      && receipt.status === "verified"
      && new Date(receipt.verified_at) >= new Date(receipt.destroyed_at));
  addCheck(
    checks,
    reviewItems,
    "destruction_dual_control_and_exact_totals",
    destructionSafe,
    "destruction_verification_failed",
    "destruction_receipts",
  );

  const hashFindings = finding(
    fixture,
    (key, value) => hashKeyPattern.test(key)
      && value !== null
      && (typeof value !== "string" || !/^[a-f0-9]{64}$/.test(value)),
  );
  addCheck(
    checks,
    reviewItems,
    "checksum_and_hash_shape",
    hashFindings.length === 0,
    "invalid_checksum_evidence",
    hashFindings[0] ?? "none",
  );

  const aggregateIds = new Set([
    ...fixture.retention_policies.map((row) => row.id),
    ...fixture.legal_holds.map((row) => row.id),
    ...fixture.subject_requests.map((row) => row.id),
    ...fixture.export_jobs.map((row) => row.id),
    ...fixture.offboarding_requests.map((row) => row.id),
    ...fixture.destruction_receipts.map((row) => row.id),
  ]);
  addCheck(
    checks,
    reviewItems,
    "audit_receipt_linkage",
    fixture.audit_receipts.every((receipt) => aggregateIds.has(receipt.aggregate_id)),
    "orphan_audit_receipt",
    "audit_receipts",
  );

  const sourceRows = rowCollections.reduce((total, rows) => total + rows.length, 0);
  const run = fixture.reconciliation_runs[0];
  const totalsSafe = fixture.reconciliation_runs.length === 1
    && Number(run.source_row_count) === sourceRows
    && Number(run.target_row_count) === sourceRows
    && Number(run.retention_policy_count) === fixture.retention_policies.length
    && Number(run.legal_hold_count) === fixture.legal_holds.length
    && Number(run.subject_request_count) === fixture.subject_requests.length
    && Number(run.export_job_count) === fixture.export_jobs.length
    && Number(run.offboarding_request_count) === fixture.offboarding_requests.length
    && Number(run.destruction_receipt_count) === fixture.destruction_receipts.length
    && Number(run.audit_receipt_count) === fixture.audit_receipts.length
    && Number(run.blocking_item_count) === 0;
  addCheck(
    checks,
    reviewItems,
    "reconciliation_control_totals",
    totalsSafe,
    "reconciliation_count_drift",
    run?.id ?? "missing",
  );

  const uniqueIds = new Set();
  const identitiesSafe = rowCollections.every((rows) => rows.every((row) => {
    if (uniqueIds.has(row.id)) return false;
    uniqueIds.add(row.id);
    return true;
  }));
  addCheck(
    checks,
    reviewItems,
    "record_identity_uniqueness",
    identitiesSafe,
    "duplicate_record_identity",
    "id",
  );

  const passedChecks = checks.filter((check) => check.passed).length;
  return {
    report_version: "phase-2-tenant-data-lifecycle-v1",
    generated_at: fixture.generated_at,
    summary: {
      source_rows: sourceRows,
      target_rows: sourceRows,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.filter((item) => item.blocking).length,
      active_legal_holds: fixture.legal_holds.filter((row) => row.status === "active").length,
      approved_exports: fixture.export_jobs.filter((row) => ["approved_for_generation", "available"].includes(row.status)).length,
      verified_destruction_receipts: fixture.destruction_receipts.filter((row) => row.status === "verified").length,
      ready_for_rehearsal: passedChecks === checks.length && reviewItems.length === 0,
      ready_for_production: false,
    },
    checks,
    review_items: reviewItems,
  };
}
