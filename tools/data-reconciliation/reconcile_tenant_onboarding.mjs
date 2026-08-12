const collections = [
  "tenants",
  "onboarding_runs",
  "steps",
  "import_plans",
  "activation_requests",
  "reconciliation_runs",
];

const requiredSteps = [
  "organization",
  "region_locale",
  "commercial_contract",
  "owner_identity",
  "academic_setup",
  "import_rehearsal",
  "launch_readiness",
];

function hasDirectIdentifiers(value, path = "") {
  if (Array.isArray(value)) {
    return value.flatMap((item, index) => hasDirectIdentifiers(item, `${path}[${index}]`));
  }
  if (!value || typeof value !== "object") return [];

  const forbidden = /(^|_)(email|phone|mobile|person_name|plain_token|secret|password|raw_payload|raw_record)$/i;
  return Object.entries(value).flatMap(([key, child]) => {
    const nextPath = path ? `${path}.${key}` : key;
    return [
      ...(forbidden.test(key) ? [nextPath] : []),
      ...hasDirectIdentifiers(child, nextPath),
    ];
  });
}

function isHash(value) {
  return typeof value === "string" && /^[a-f0-9]{64}$/.test(value);
}

export function reconcileTenantOnboarding(fixture) {
  const checks = [];
  const reviewItems = [];
  const tenants = new Map(fixture.tenants.map((tenant) => [tenant.id, tenant]));
  const runs = new Map(fixture.onboarding_runs.map((run) => [run.id, run]));

  const directIdentifiers = hasDirectIdentifiers(fixture);
  checks.push({ control: "privacy_boundary", passed: directIdentifiers.length === 0 });
  for (const path of directIdentifiers) {
    reviewItems.push({ issue_type: "direct_identifier_or_secret", reference: path, blocking: true });
  }

  const linked = [
    ...fixture.onboarding_runs,
    ...fixture.steps,
    ...fixture.import_plans,
    ...fixture.activation_requests,
    ...fixture.reconciliation_runs,
  ].every((item) => tenants.has(item.tenant_id));
  checks.push({ control: "tenant_reference_integrity", passed: linked });
  if (!linked) reviewItems.push({ issue_type: "orphan_tenant_reference", reference: "tenant_id", blocking: true });

  let stepCoverage = true;
  for (const run of fixture.onboarding_runs) {
    const steps = fixture.steps.filter((step) => step.onboarding_run_id === run.id);
    const keys = new Set(steps.map((step) => step.step_key));
    const exact = steps.length === 7
      && requiredSteps.every((key) => keys.has(key))
      && steps.every((step) => step.status === "completed");
    if (!exact) {
      stepCoverage = false;
      reviewItems.push({ issue_type: "onboarding_step_gap", reference: run.id, blocking: true });
    }
  }
  checks.push({ control: "seven_step_coverage", passed: stepCoverage });

  const evidenceSafe = [
    ...fixture.onboarding_runs.map((item) => item.configuration_checksum),
    ...fixture.steps.map((item) => item.evidence_checksum),
    ...fixture.import_plans.flatMap((item) => [
      item.source_checksum,
      item.mapping_checksum,
      item.report_checksum,
      item.review_evidence_checksum,
    ]),
    ...fixture.activation_requests.flatMap((item) => [
      item.readiness_checksum,
      item.approval_evidence_checksum,
    ]),
    ...fixture.reconciliation_runs.flatMap((item) => [item.source_checksum, item.report_checksum]),
  ].every(isHash);
  checks.push({ control: "checksum_evidence", passed: evidenceSafe });
  if (!evidenceSafe) reviewItems.push({ issue_type: "invalid_checksum_evidence", reference: "checksum", blocking: true });

  let importControls = true;
  for (const plan of fixture.import_plans) {
    if (
      !runs.has(plan.onboarding_run_id)
      || plan.status !== "approved"
      || Number(plan.source_row_count) !== Number(plan.target_row_count)
      || Number(plan.blocking_item_count) !== 0
    ) {
      importControls = false;
      reviewItems.push({ issue_type: "import_control_drift", reference: plan.id, blocking: true });
    }
  }
  checks.push({ control: "import_control_totals", passed: importControls });

  const importActorSeparation = fixture.import_plans.every(
    (plan) => plan.requested_by_hash !== plan.reviewed_by_hash,
  );
  checks.push({ control: "import_maker_checker", passed: importActorSeparation });
  if (!importActorSeparation) reviewItems.push({ issue_type: "import_self_approval", reference: "import_plans", blocking: true });

  let activationGovernance = true;
  for (const request of fixture.activation_requests) {
    const run = runs.get(request.onboarding_run_id);
    if (
      !run
      || request.status !== "approved"
      || request.requested_by_hash === request.approved_by_hash
      || request.readiness_checksum !== run.configuration_checksum
    ) {
      activationGovernance = false;
      reviewItems.push({ issue_type: "activation_governance_failed", reference: request.id, blocking: true });
    }
  }
  checks.push({ control: "activation_maker_checker", passed: activationGovernance });

  const statusAlignment = fixture.onboarding_runs.every((run) => {
    const tenant = tenants.get(run.tenant_id);
    return tenant && run.status === "activated" && tenant.status === "active";
  });
  checks.push({ control: "activation_status_alignment", passed: statusAlignment });
  if (!statusAlignment) reviewItems.push({ issue_type: "activation_status_drift", reference: "tenants", blocking: true });

  const uniqueKeys = [
    ["onboarding_key", fixture.onboarding_runs],
    ["import_key", fixture.import_plans],
    ["request_key", fixture.activation_requests],
    ["run_key", fixture.reconciliation_runs],
  ].every(([field, items]) => new Set(items.map((item) => item[field])).size === items.length);
  checks.push({ control: "idempotency_key_uniqueness", passed: uniqueKeys });
  if (!uniqueKeys) reviewItems.push({ issue_type: "duplicate_idempotency_key", reference: "keys", blocking: true });

  const sourceRows = collections.reduce((total, key) => total + fixture[key].length, 0);
  const reconciliationExact = fixture.reconciliation_runs.every(
    (run) => Number(run.source_row_count) === sourceRows
      && Number(run.target_row_count) === sourceRows
      && Number(run.required_step_count) === 7
      && Number(run.completed_step_count) === 7
      && Number(run.blocking_item_count) === 0
      && Number(run.control_count) === 11
      && Number(run.passed_control_count) === 11,
  );
  checks.push({ control: "reconciliation_control_totals", passed: reconciliationExact });
  if (!reconciliationExact) {
    reviewItems.push({ issue_type: "onboarding_reconciliation_drift", reference: "reconciliation_runs", blocking: true });
  }

  const runLinkage = fixture.steps.every((step) => runs.has(step.onboarding_run_id))
    && fixture.import_plans.every((plan) => runs.has(plan.onboarding_run_id))
    && fixture.activation_requests.every((request) => runs.has(request.onboarding_run_id));
  checks.push({ control: "onboarding_run_linkage", passed: runLinkage });
  if (!runLinkage) reviewItems.push({ issue_type: "orphan_onboarding_run", reference: "onboarding_run_id", blocking: true });

  const passedChecks = checks.filter((check) => check.passed).length;
  return {
    report_version: "phase-2-tenant-onboarding-v1",
    generated_from: fixture.fixture_id,
    summary: {
      source_rows: sourceRows,
      target_rows: sourceRows,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.filter((item) => item.blocking).length,
      onboarding_runs: fixture.onboarding_runs.length,
      completed_steps: fixture.steps.length,
      approved_import_plans: fixture.import_plans.filter((item) => item.status === "approved").length,
      activated_tenants: fixture.tenants.filter((item) => item.status === "active").length,
      ready_for_rehearsal: passedChecks === checks.length && reviewItems.length === 0,
      ready_for_production: false,
    },
    checks,
    review_items: reviewItems,
    note: "Sanitized deterministic onboarding evidence only; this is not PostgreSQL, provider, production-data or stakeholder activation proof.",
  };
}
