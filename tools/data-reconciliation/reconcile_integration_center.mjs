import { createHash } from "node:crypto";
import { readFile } from "node:fs/promises";

const hash = (value) => createHash("sha256").update(JSON.stringify(value)).digest("hex");
const directKey = /^(email|phone|mobile|name|password|secret|api_key|access_token|refresh_token|authorization)$/i;

function rows(fixture) {
  return [
    ...fixture.profiles,
    ...fixture.secret_references,
    ...fixture.service_accounts,
    ...fixture.webhook_events,
    ...fixture.delivery_attempts,
    ...fixture.health_checks,
    ...fixture.rate_limit_windows,
    ...fixture.reconciliations,
    ...fixture.audit_receipts,
  ];
}

function hasDirectValue(value, key = "") {
  if (directKey.test(key)) return true;
  if (Array.isArray(value)) return value.some((item) => hasDirectValue(item));
  if (value && typeof value === "object") {
    return Object.entries(value).some(([childKey, child]) => hasDirectValue(child, childKey));
  }
  if (typeof value !== "string") return false;
  return /(?:[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}|bearer\s+[a-z0-9._-]+)/i.test(value);
}

export function reconcileIntegrationCenter(fixture) {
  const issues = [];
  const allRows = rows(fixture);
  const expectedTenant = fixture.metadata.tenant_id;
  const push = (issue_type, detail) => issues.push({ issue_type, detail });

  if (hasDirectValue(fixture.metadata) || allRows.some((row) => hasDirectValue(row))) {
    push("direct_identifier_or_secret", "Direct identity or secret material was found.");
  }
  if (allRows.some((row) => row.tenant_id !== expectedTenant)) {
    push("cross_tenant_integration_row", "An integration row is outside the rehearsal tenant.");
  }

  const profileKeys = new Set();
  const profileIds = new Set(fixture.profiles.map((profile) => profile.id));
  const activeSlots = new Set();
  const versions = new Map();
  for (const profile of fixture.profiles) {
    if (profileKeys.has(profile.profile_key_hash)) push("duplicate_profile_key", profile.id);
    profileKeys.add(profile.profile_key_hash);
    const slot = `${profile.provider_code}|${profile.environment}`;
    const previous = versions.get(slot) ?? 0;
    if (profile.version !== previous + 1) push("profile_version_gap", profile.id);
    versions.set(slot, profile.version);
    if (profile.status === "active") {
      if (activeSlots.has(slot)) push("multiple_active_profile_versions", slot);
      activeSlots.add(slot);
    }
    if (profile.status === "active" && profile.requested_by_hash === profile.approved_by_hash) {
      push("profile_self_approval", profile.id);
    }
  }

  const rotationVersions = new Map();
  for (const secret of fixture.secret_references) {
    if (!profileIds.has(secret.profile_id)) push("orphan_secret_reference", secret.id);
    if (!/^(vault|kms|secretsmanager|keyvault|doppler):\/\//.test(secret.secret_reference)) {
      push("raw_or_invalid_secret_reference", secret.id);
    }
    if (secret.requested_by_hash === secret.approved_by_hash) push("secret_rotation_self_approval", secret.id);
    const previous = rotationVersions.get(secret.profile_id) ?? 0;
    if (secret.version !== previous + 1) push("secret_rotation_version_gap", secret.id);
    rotationVersions.set(secret.profile_id, secret.version);
  }

  for (const account of fixture.service_accounts) {
    if (!profileIds.has(account.profile_id)) push("orphan_service_account", account.id);
    const days = (Date.parse(account.expires_at) - Date.parse(account.issued_at)) / 86_400_000;
    if (!account.scope_codes.length || days > 90 || account.requested_by_hash === account.approved_by_hash) {
      push("invalid_service_account", account.id);
    }
  }

  const eventKeys = new Set();
  for (const event of fixture.webhook_events) {
    const key = `${event.profile_id}|${event.provider_event_hash}`;
    if (eventKeys.has(key)) push("duplicate_webhook_event", event.id);
    eventKeys.add(key);
    if (!profileIds.has(event.profile_id)) push("orphan_webhook_event", event.id);
    const trusted = event.signature_valid && event.timestamp_fresh;
    if ((!trusted && event.status !== "quarantined")
      || (event.status === "released" && (!trusted || event.received_by_hash === event.released_by_hash))) {
      push("invalid_webhook_trust_transition", event.id);
    }
  }

  const deliveryGroups = new Map();
  for (const attempt of fixture.delivery_attempts) {
    if (!profileIds.has(attempt.profile_id)) push("orphan_delivery_attempt", attempt.id);
    const group = deliveryGroups.get(attempt.delivery_key_hash) ?? [];
    group.push(attempt);
    deliveryGroups.set(attempt.delivery_key_hash, group);
    if (attempt.attempt_number > 5
      || (attempt.status === "retry_scheduled" && !attempt.next_retry_at)) {
      push("invalid_delivery_retry", attempt.id);
    }
  }
  for (const [deliveryKey, attempts] of deliveryGroups) {
    attempts.sort((a, b) => a.attempt_number - b.attempt_number);
    if (attempts.some((attempt, index) => attempt.attempt_number !== index + 1)) {
      push("delivery_attempt_gap", deliveryKey);
    }
  }

  for (const health of fixture.health_checks) {
    const validity = Date.parse(health.expires_at) - Date.parse(health.checked_at);
    if (!profileIds.has(health.profile_id) || validity <= 0 || validity > 900_000) {
      push("invalid_health_evidence", health.id);
    }
  }

  for (const window of fixture.rate_limit_windows) {
    if (!profileIds.has(window.profile_id)
      || window.consumed_count > window.limit_count
      || Date.parse(window.window_ends_at) <= Date.parse(window.window_started_at)) {
      push("invalid_rate_limit_window", window.id);
    }
  }

  const aggregateIds = new Set([
    ...profileIds,
    ...fixture.webhook_events.map((row) => row.id),
    ...fixture.delivery_attempts.map((row) => row.id),
    ...fixture.reconciliations.map((row) => row.id),
  ]);
  if (fixture.audit_receipts.some((receipt) => !aggregateIds.has(receipt.aggregate_id))) {
    push("orphan_audit_receipt", "Audit receipt has no governed aggregate.");
  }

  const expected = {
    profile_count: fixture.profiles.length,
    active_profile_count: fixture.profiles.filter((profile) => profile.status === "active").length,
    secret_reference_count: fixture.secret_references.length,
    service_account_count: fixture.service_accounts.length,
    webhook_event_count: fixture.webhook_events.length,
    delivery_attempt_count: fixture.delivery_attempts.length,
    health_check_count: fixture.health_checks.length,
  };
  const reconciliation = fixture.reconciliations[0];
  if (!reconciliation
    || Object.entries(expected).some(([key, value]) => reconciliation[key] !== value)
    || reconciliation.control_count !== 17
    || reconciliation.passed_control_count !== 17
    || reconciliation.blocking_item_count !== 0) {
    push("reconciliation_control_drift", "Integration control totals do not match the evidence ledger.");
  }

  const controlNames = [
    "tenant_scope",
    "privacy_and_secret_boundary",
    "profile_key_uniqueness",
    "profile_version_monotonicity",
    "profile_maker_checker",
    "single_active_provider_profile",
    "secret_reference_only",
    "secret_rotation_governance",
    "service_account_scope_and_expiry",
    "webhook_event_identity",
    "webhook_trust_and_quarantine",
    "webhook_release_actor_separation",
    "delivery_attempt_monotonicity",
    "bounded_delivery_retry",
    "server_rate_limit_windows",
    "expiring_health_evidence",
    "audit_and_exact_reconciliation",
  ];
  const blocking = issues.length;

  return {
    report_version: "integration-control-center-v1",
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
  const fixturePath = process.argv[2] ?? new URL("./fixtures/integration-center-sanitized-sample.json", import.meta.url);
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileIntegrationCenter(fixture), null, 2)}\n`);
}
