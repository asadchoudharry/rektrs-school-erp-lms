const collections = [
  "tenants",
  "policies",
  "entitlements",
  "overrides",
  "usage_events",
  "controls",
  "evaluations",
  "reconciliation_runs",
];

function hasDirectIdentifiers(value, path = "") {
  if (Array.isArray(value)) {
    return value.flatMap((item, index) => hasDirectIdentifiers(item, `${path}[${index}]`));
  }
  if (!value || typeof value !== "object") return [];

  const forbidden = /(^|_)(email|phone|mobile|name|plain_token|secret|password|raw_payload|subject_reference)$/i;
  return Object.entries(value).flatMap(([key, child]) => {
    const nextPath = path ? `${path}.${key}` : key;
    return [
      ...(forbidden.test(key) ? [nextPath] : []),
      ...hasDirectIdentifiers(child, nextPath),
    ];
  });
}

function checksumFields(value, path = "") {
  if (Array.isArray(value)) {
    return value.flatMap((item, index) => checksumFields(item, `${path}[${index}]`));
  }
  if (!value || typeof value !== "object") return [];

  return Object.entries(value).flatMap(([key, child]) => {
    const nextPath = path ? `${path}.${key}` : key;
    return [
      ...(key.endsWith("checksum") ? [{ path: nextPath, value: child }] : []),
      ...checksumFields(child, nextPath),
    ];
  });
}

export function reconcilePlatformEntitlements(fixture) {
  const reviewItems = [];
  const checks = [];
  const ids = (items) => new Set(items.map((item) => item.id));
  const byId = (items) => new Map(items.map((item) => [item.id, item]));
  const tenants = ids(fixture.tenants);
  const policies = byId(fixture.policies);
  const entitlements = byId(fixture.entitlements);

  const direct = hasDirectIdentifiers(fixture);
  checks.push({ control: "privacy_boundary", passed: direct.length === 0 });
  direct.forEach((field) => reviewItems.push({
    issue_type: "direct_identifier_or_secret",
    reference: field,
    blocking: true,
  }));

  const tenantSafe = [
    ...fixture.entitlements,
    ...fixture.overrides,
    ...fixture.usage_events,
    ...fixture.controls,
    ...fixture.evaluations,
    ...fixture.reconciliation_runs,
  ].every((row) => tenants.has(row.tenant_id));
  checks.push({ control: "tenant_reference_integrity", passed: tenantSafe });
  if (!tenantSafe) reviewItems.push({ issue_type: "foreign_tenant_reference", reference: "tenant_id", blocking: true });

  const policyKeys = new Set();
  const policySafe = fixture.policies.every((policy) => {
    const unique = !policyKeys.has(`${policy.plan_id}:${policy.version}`);
    policyKeys.add(`${policy.plan_id}:${policy.version}`);
    return unique
      && policy.status === "published"
      && policy.requested_by_hash !== policy.approved_by_hash;
  });
  checks.push({ control: "policy_maker_checker", passed: policySafe });
  if (!policySafe) reviewItems.push({ issue_type: "unsafe_policy_version", reference: "policies", blocking: true });

  const entitlementSafe = fixture.entitlements.every((entitlement) =>
    tenants.has(entitlement.tenant_id)
      && policies.has(entitlement.policy_id)
      && Number(entitlement.version) >= 1
      && typeof entitlement.enabled === "boolean"
      && Object.values(entitlement.limits).every((limit) => Number.isInteger(limit) && limit > 0));
  checks.push({ control: "entitlement_policy_links", passed: entitlementSafe });
  if (!entitlementSafe) reviewItems.push({ issue_type: "unsafe_entitlement_policy_link", reference: "entitlements", blocking: true });

  const overrideSafe = fixture.overrides.every((override) => {
    const entitlement = entitlements.get(override.entitlement_id);
    return entitlement
      && entitlement.tenant_id === override.tenant_id
      && override.status === "approved"
      && override.requested_by_hash !== override.approved_by_hash
      && Number(override.applied_version) === Number(override.expected_version) + 1
      && override.expires_at > fixture.generated_at;
  });
  checks.push({ control: "override_version_and_expiry", passed: overrideSafe });
  if (!overrideSafe) reviewItems.push({ issue_type: "override_governance_failed", reference: "overrides", blocking: true });

  const usageKeys = new Set();
  const usageGroups = new Map();
  let usageSafe = true;
  for (const event of fixture.usage_events) {
    const entitlement = entitlements.get(event.entitlement_id);
    const identity = `${event.tenant_id}:${event.event_key_hash}`;
    const groupKey = `${event.tenant_id}:${event.meter_key}:${event.window_starts_at}:${event.window_ends_at}`;
    const nextAggregate = (usageGroups.get(groupKey) ?? 0) + Number(event.quantity);
    if (
      usageKeys.has(identity)
      || !entitlement
      || entitlement.tenant_id !== event.tenant_id
      || Number(event.quantity) <= 0
      || Number(event.aggregate_quantity) !== nextAggregate
      || event.window_starts_at >= event.window_ends_at
    ) usageSafe = false;
    usageKeys.add(identity);
    usageGroups.set(groupKey, nextAggregate);
  }
  checks.push({ control: "usage_replay_and_aggregate", passed: usageSafe });
  if (!usageSafe) reviewItems.push({ issue_type: "usage_meter_drift", reference: "usage_events", blocking: true });

  const controlKeys = new Set();
  const controlsSafe = fixture.controls.every((control) => {
    const key = `${control.tenant_id}:${control.request_key}`;
    const validKillSwitch = control.control_type !== "kill_switch"
      || (control.desired_state === "disabled" && Number(control.allocation_basis_points) === 0);
    const validRollout = control.control_type !== "rollout"
      || (Number(control.allocation_basis_points) >= 0 && Number(control.allocation_basis_points) <= 10000);
    const safe = !controlKeys.has(key)
      && control.status === "active"
      && control.requested_by_hash !== control.approved_by_hash
      && validKillSwitch
      && validRollout
      && control.effective_at < control.expires_at;
    controlKeys.add(key);
    return safe;
  });
  checks.push({ control: "rollout_and_kill_switch_governance", passed: controlsSafe });
  if (!controlsSafe) reviewItems.push({ issue_type: "feature_control_governance_failed", reference: "controls", blocking: true });

  const allowedReasons = new Set([
    "entitled",
    "not_entitled",
    "override_expired",
    "kill_switch_active",
    "rollout_included",
    "rollout_excluded",
    "quota_exceeded",
  ]);
  const evaluationsSafe = fixture.evaluations.every((evaluation) => {
    const entitlement = entitlements.get(evaluation.entitlement_id);
    return entitlement
      && entitlement.tenant_id === evaluation.tenant_id
      && allowedReasons.has(evaluation.reason_code)
      && typeof evaluation.allowed === "boolean"
      && Number(evaluation.entitlement_version) === Number(entitlement.version);
  });
  checks.push({ control: "explainable_decision_receipts", passed: evaluationsSafe });
  if (!evaluationsSafe) reviewItems.push({ issue_type: "invalid_entitlement_evaluation", reference: "evaluations", blocking: true });

  const quotaSafe = fixture.usage_events.every((event) => {
    const entitlement = entitlements.get(event.entitlement_id);
    const serverLimit = entitlement?.limits?.[event.meter_key];
    const expectedDecision = Number(event.aggregate_quantity) <= Number(serverLimit)
      ? "within_limit"
      : "limit_exceeded";
    return Number(event.limit_quantity) === Number(serverLimit)
      && event.decision === expectedDecision;
  });
  checks.push({ control: "server_owned_quota_decision", passed: quotaSafe });
  if (!quotaSafe) reviewItems.push({ issue_type: "client_or_drifting_quota_truth", reference: "usage_events", blocking: true });

  const killSwitchSafe = fixture.controls
    .filter((control) => control.control_type === "kill_switch")
    .every((control) => fixture.evaluations.some((evaluation) =>
      evaluation.tenant_id === control.tenant_id
        && evaluation.feature_key === control.feature_key
        && evaluation.allowed === false
        && evaluation.reason_code === "kill_switch_active"));
  checks.push({ control: "kill_switch_precedence", passed: killSwitchSafe });
  if (!killSwitchSafe) reviewItems.push({ issue_type: "kill_switch_precedence_failed", reference: "evaluations", blocking: true });

  const hashesSafe = checksumFields(fixture).every(({ value }) =>
    typeof value === "string" && /^[a-f0-9]{64}$/.test(value));
  checks.push({ control: "checksum_shape", passed: hashesSafe });
  if (!hashesSafe) reviewItems.push({ issue_type: "invalid_checksum_evidence", reference: "checksum", blocking: true });

  const sourceRows = collections.reduce((total, name) => total + fixture[name].length, 0);
  const run = fixture.reconciliation_runs[0];
  const countsSafe = fixture.reconciliation_runs.length === 1
    && Number(run.source_row_count) === sourceRows
    && Number(run.target_row_count) === sourceRows
    && Number(run.policy_count) === fixture.policies.length
    && Number(run.override_count) === fixture.overrides.length
    && Number(run.usage_event_count) === fixture.usage_events.length
    && Number(run.control_count) === fixture.controls.length
    && Number(run.evaluation_count) === fixture.evaluations.length
    && Number(run.blocking_item_count) === 0;
  checks.push({ control: "reconciliation_control_totals", passed: countsSafe });
  if (!countsSafe) reviewItems.push({ issue_type: "reconciliation_count_drift", reference: run?.id ?? "missing", blocking: true });

  const uniqueIds = new Set();
  const identitiesSafe = collections.every((name) => fixture[name].every((row) => {
    if (uniqueIds.has(row.id)) return false;
    uniqueIds.add(row.id);
    return true;
  }));
  checks.push({ control: "record_identity_uniqueness", passed: identitiesSafe });
  if (!identitiesSafe) reviewItems.push({ issue_type: "duplicate_record_identity", reference: "id", blocking: true });

  const passedChecks = checks.filter((check) => check.passed).length;

  return {
    report_version: "phase-2-platform-entitlements-v1",
    generated_at: fixture.generated_at,
    summary: {
      source_rows: sourceRows,
      target_rows: sourceRows,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.filter((item) => item.blocking).length,
      allowed_evaluations: fixture.evaluations.filter((row) => row.allowed).length,
      denied_evaluations: fixture.evaluations.filter((row) => !row.allowed).length,
      ready_for_rehearsal: passedChecks === checks.length && reviewItems.length === 0,
      ready_for_production: false,
    },
    checks,
    review_items: reviewItems,
  };
}
