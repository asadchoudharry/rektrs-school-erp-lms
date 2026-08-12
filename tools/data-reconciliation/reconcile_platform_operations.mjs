const collections = [
  "service_snapshots",
  "queue_snapshots",
  "incidents",
  "incident_events",
  "action_requests",
  "restore_verifications",
  "audit_receipts",
  "reconciliation_runs",
];

const forbiddenKeyPattern = /(^|_)(email|phone|password|secret|token|raw|payload|ip_address|device_id|user_id)($|_)/i;
const hashKeyPattern = /(_checksum|_hash)$/;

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

function directIdentifierOrSecret(fixture) {
  const findings = [];
  walk(fixture, ({ key, value, path }) => {
    if (forbiddenKeyPattern.test(key) && value !== null && value !== "") {
      findings.push(path.join("."));
    }
  });
  return findings;
}

function checksumFields(fixture) {
  const fields = [];
  walk(fixture, ({ key, value, path }) => {
    if (hashKeyPattern.test(key) && value !== null) fields.push({ key, value, path });
  });
  return fields;
}

function incidentTransitionSafe(events, incident) {
  const ordered = events
    .filter((event) => event.incident_id === incident.id)
    .sort((left, right) => new Date(left.occurred_at) - new Date(right.occurred_at));
  const allowed = new Map([
    ["none:opened", "open"],
    ["open:acknowledge", "investigating"],
    ["investigating:mitigate", "monitoring"],
    ["monitoring:resolve", "resolved"],
  ]);
  let state = "none";
  for (const event of ordered) {
    const next = allowed.get(`${state}:${event.transition}`);
    if (!next || event.from_status !== state || event.to_status !== next) return false;
    state = next;
  }

  return state === incident.status;
}

export function reconcilePlatformOperations(fixture) {
  const checks = [];
  const reviewItems = [];
  const tenantIds = new Set(fixture.tenants.map((tenant) => tenant.id));
  const rowCollections = collections.map((name) => fixture[name]);

  const tenantReferencesSafe = rowCollections.every((rows) =>
    rows.every((row) => tenantIds.has(row.tenant_id)));
  checks.push({ control: "tenant_reference_integrity", passed: tenantReferencesSafe });
  if (!tenantReferencesSafe) reviewItems.push({ issue_type: "foreign_or_unknown_tenant", reference: "tenant_id", blocking: true });

  const privacyFindings = directIdentifierOrSecret(fixture);
  const privacySafe = privacyFindings.length === 0;
  checks.push({ control: "direct_identifier_and_secret_absence", passed: privacySafe });
  if (!privacySafe) reviewItems.push({ issue_type: "direct_identifier_or_secret", reference: privacyFindings[0], blocking: true });

  const snapshotWindowsSafe = fixture.service_snapshots.every((row) =>
    new Date(row.window_starts_at) < new Date(row.window_ends_at)
      && new Date(row.observed_at) >= new Date(row.window_starts_at)
      && new Date(row.observed_at) <= new Date(row.window_ends_at));
  checks.push({ control: "bounded_observation_windows", passed: snapshotWindowsSafe });
  if (!snapshotWindowsSafe) reviewItems.push({ issue_type: "invalid_observation_window", reference: "service_snapshots", blocking: true });

  const sliMathSafe = fixture.service_snapshots.every((row) => {
    const availability = Math.floor((Number(row.success_count) * 10000) / Math.max(1, Number(row.request_count)));
    return Number(row.success_count) <= Number(row.request_count)
      && Number(row.availability_basis_points) === availability
      && Number(row.error_rate_basis_points) === 10000 - availability;
  });
  checks.push({ control: "sli_computation_integrity", passed: sliMathSafe });
  if (!sliMathSafe) reviewItems.push({ issue_type: "sli_math_drift", reference: "service_snapshots", blocking: true });

  const burnRateSafe = fixture.service_snapshots.every((row) => {
    const budget = Math.max(1, 10000 - Number(row.target_availability_basis_points));
    const burn = Math.floor((Number(row.error_rate_basis_points) * 10000) / budget);
    return Number(row.error_budget_burn_basis_points) === burn;
  });
  checks.push({ control: "error_budget_burn_derivation", passed: burnRateSafe });
  if (!burnRateSafe) reviewItems.push({ issue_type: "burn_rate_drift", reference: "service_snapshots", blocking: true });

  const statusSafe = fixture.service_snapshots.every((row) => {
    const unhealthy = Number(row.availability_basis_points) < Number(row.target_availability_basis_points)
      || Number(row.p95_latency_ms) > Number(row.target_latency_ms);
    const expected = unhealthy
      ? (Number(row.error_budget_burn_basis_points) >= 20000 ? "fast_burn" : "degraded")
      : "healthy";
    return row.status === expected;
  });
  checks.push({ control: "server_owned_slo_status", passed: statusSafe });
  if (!statusSafe) reviewItems.push({ issue_type: "client_asserted_health_state", reference: "service_snapshots", blocking: true });

  const queueTruthSafe = fixture.queue_snapshots.every((row) => {
    const expected = Number(row.dead_letter_count) > 0
      ? "blocked"
      : (Number(row.queue_depth) > Number(row.depth_threshold)
        || Number(row.oldest_age_seconds) > Number(row.age_threshold_seconds)
          ? "degraded"
          : "healthy");
    return row.status === expected;
  });
  checks.push({ control: "queue_threshold_integrity", passed: queueTruthSafe });
  if (!queueTruthSafe) reviewItems.push({ issue_type: "queue_status_drift", reference: "queue_snapshots", blocking: true });

  const incidentIds = new Set(fixture.incidents.map((incident) => incident.id));
  const incidentTimelineSafe = fixture.incident_events.every((event) => incidentIds.has(event.incident_id))
    && fixture.incidents.every((incident) => incidentTransitionSafe(fixture.incident_events, incident));
  checks.push({ control: "incident_timeline_state_machine", passed: incidentTimelineSafe });
  if (!incidentTimelineSafe) reviewItems.push({ issue_type: "invalid_incident_timeline", reference: "incident_events", blocking: true });

  const incidentGovernanceSafe = fixture.incidents.every((incident) =>
    ["sev1", "sev2", "sev3", "sev4"].includes(incident.severity)
      && (incident.status === "open" || typeof incident.incident_commander_hash === "string")
      && (incident.status !== "resolved"
        || (typeof incident.resolution_checksum === "string" && Boolean(incident.postmortem_due_at))));
  checks.push({ control: "incident_ownership_and_postmortem", passed: incidentGovernanceSafe });
  if (!incidentGovernanceSafe) reviewItems.push({ issue_type: "incident_governance_failed", reference: "incidents", blocking: true });

  const actionTypes = new Set(["queue_replay", "webhook_replay", "cache_purge", "tenant_restore", "maintenance_mode"]);
  const actionMakerCheckerSafe = fixture.action_requests.every((action) =>
    actionTypes.has(action.action_type)
      && (action.status !== "approved_for_execution"
        || (action.approved_by_hash && action.requested_by_hash !== action.approved_by_hash)));
  checks.push({ control: "runbook_maker_checker", passed: actionMakerCheckerSafe });
  if (!actionMakerCheckerSafe) reviewItems.push({ issue_type: "runbook_self_approval", reference: "action_requests", blocking: true });

  const actionBoundarySafe = fixture.action_requests.every((action) =>
    new Date(action.expires_at) > new Date(fixture.generated_at)
      && /^[a-f0-9]{64}$/.test(action.resource_reference_hash)
      && /^[a-f0-9]{64}$/.test(action.dry_run_checksum)
      && /^[a-f0-9]{64}$/.test(action.rollback_plan_checksum)
      && action.status !== "executed");
  checks.push({ control: "allowlist_expiry_dry_run_and_rollback", passed: actionBoundarySafe });
  if (!actionBoundarySafe) reviewItems.push({ issue_type: "unsafe_runbook_boundary", reference: "action_requests", blocking: true });

  const restoreSafe = fixture.restore_verifications.every((restore) =>
    restore.executed_by_hash !== restore.verified_by_hash
      && Number(restore.source_row_count) === Number(restore.restored_row_count)
      && restore.control_totals_match === true
      && Number(restore.measured_rpo_seconds) <= 300
      && Number(restore.measured_rto_seconds) <= 1800
      && restore.status === "verified");
  checks.push({ control: "restore_dual_control_rpo_rto", passed: restoreSafe });
  if (!restoreSafe) reviewItems.push({ issue_type: "restore_verification_failed", reference: "restore_verifications", blocking: true });

  const aggregateIds = new Set([
    ...fixture.service_snapshots.map((row) => row.id),
    ...fixture.queue_snapshots.map((row) => row.id),
    ...fixture.incidents.map((row) => row.id),
    ...fixture.action_requests.map((row) => row.id),
    ...fixture.restore_verifications.map((row) => row.id),
  ]);
  const auditLinkageSafe = fixture.audit_receipts.every((receipt) =>
    aggregateIds.has(receipt.aggregate_id));
  checks.push({ control: "audit_receipt_linkage", passed: auditLinkageSafe });
  if (!auditLinkageSafe) reviewItems.push({ issue_type: "orphan_audit_receipt", reference: "audit_receipts", blocking: true });

  const hashesSafe = checksumFields(fixture).every(({ value }) =>
    typeof value === "string" && /^[a-f0-9]{64}$/.test(value));
  checks.push({ control: "checksum_shape", passed: hashesSafe });
  if (!hashesSafe) reviewItems.push({ issue_type: "invalid_checksum_evidence", reference: "checksum", blocking: true });

  const sourceRows = rowCollections.reduce((total, rows) => total + rows.length, 0);
  const run = fixture.reconciliation_runs[0];
  const totalsSafe = fixture.reconciliation_runs.length === 1
    && Number(run.source_row_count) === sourceRows
    && Number(run.target_row_count) === sourceRows
    && Number(run.service_snapshot_count) === fixture.service_snapshots.length
    && Number(run.queue_snapshot_count) === fixture.queue_snapshots.length
    && Number(run.incident_count) === fixture.incidents.length
    && Number(run.incident_event_count) === fixture.incident_events.length
    && Number(run.action_request_count) === fixture.action_requests.length
    && Number(run.restore_verification_count) === fixture.restore_verifications.length
    && Number(run.audit_receipt_count) === fixture.audit_receipts.length
    && Number(run.blocking_item_count) === 0;
  checks.push({ control: "reconciliation_control_totals", passed: totalsSafe });
  if (!totalsSafe) reviewItems.push({ issue_type: "reconciliation_count_drift", reference: run?.id ?? "missing", blocking: true });

  const uniqueIds = new Set();
  const identitiesSafe = rowCollections.every((rows) => rows.every((row) => {
    if (uniqueIds.has(row.id)) return false;
    uniqueIds.add(row.id);
    return true;
  }));
  checks.push({ control: "record_identity_uniqueness", passed: identitiesSafe });
  if (!identitiesSafe) reviewItems.push({ issue_type: "duplicate_record_identity", reference: "id", blocking: true });

  const passedChecks = checks.filter((check) => check.passed).length;
  return {
    report_version: "phase-2-platform-operations-v1",
    generated_at: fixture.generated_at,
    summary: {
      source_rows: sourceRows,
      target_rows: sourceRows,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.filter((item) => item.blocking).length,
      incidents: fixture.incidents.length,
      approved_runbooks: fixture.action_requests.filter((row) => row.status === "approved_for_execution").length,
      verified_restores: fixture.restore_verifications.filter((row) => row.status === "verified").length,
      ready_for_rehearsal: passedChecks === checks.length && reviewItems.length === 0,
      ready_for_production: false,
    },
    checks,
    review_items: reviewItems,
  };
}
