import { createHash } from "node:crypto";
import { readFile } from "node:fs/promises";

const hash = (value) => createHash("sha256").update(JSON.stringify(value)).digest("hex");
const directKey = /^(email|phone|mobile|name|password|secret|api_key|access_token|refresh_token|authorization|credential)$/i;

function rows(fixture) {
  return [
    ...fixture.configuration_sets,
    ...fixture.configuration_versions,
    ...fixture.scope_overrides,
    ...fixture.reference_catalogs,
    ...fixture.reference_values,
    ...fixture.number_sequences,
    ...fixture.number_allocations,
    ...fixture.drift_receipts,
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

export function reconcileConfigurationCenter(fixture) {
  const issues = [];
  const allRows = rows(fixture);
  const tenantId = fixture.metadata.tenant_id;
  const push = (issue_type, detail) => issues.push({ issue_type, detail });

  if (hasDirectValue(fixture.metadata) || allRows.some((row) => hasDirectValue(row))) {
    push("direct_identifier_or_secret", "Direct identity or secret material was found.");
  }
  if (allRows.some((row) => row.tenant_id !== tenantId)) {
    push("cross_tenant_configuration_row", "A configuration row is outside the rehearsal tenant.");
  }

  const setIds = new Set();
  const setKeys = new Set();
  for (const set of fixture.configuration_sets) {
    if (setKeys.has(set.set_key_hash)) push("duplicate_configuration_set_key", set.id);
    setKeys.add(set.set_key_hash);
    setIds.add(set.id);
  }

  const versionIds = new Set();
  const versionsBySet = new Map();
  for (const version of fixture.configuration_versions) {
    versionIds.add(version.id);
    if (!setIds.has(version.configuration_set_id)) push("orphan_configuration_version", version.id);
    if (version.requested_by_hash === version.approved_by_hash && ["approved", "published", "superseded"].includes(version.status)) {
      push("configuration_self_approval", version.id);
    }
    if (hasDirectValue(version.configuration_json)) push("secret_bearing_configuration", version.id);
    const group = versionsBySet.get(version.configuration_set_id) ?? [];
    group.push(version);
    versionsBySet.set(version.configuration_set_id, group);
  }
  for (const [setId, versions] of versionsBySet) {
    versions.sort((a, b) => a.version - b.version);
    if (versions.some((version, index) => version.version !== index + 1)) {
      push("configuration_version_gap", setId);
    }
    if (versions.filter((version) => version.status === "published").length !== 1) {
      push("published_version_cardinality", setId);
    }
    if (versions.some((version) => version.status === "published" && !version.impact_checksum)) {
      push("missing_impact_evidence", setId);
    }
  }

  const overrideKeys = new Set();
  for (const override of fixture.scope_overrides) {
    if (!versionIds.has(override.configuration_version_id)) push("orphan_scope_override", override.id);
    const key = `${override.configuration_version_id}|${override.scope_type}|${override.scope_id}`;
    if (overrideKeys.has(key)) push("duplicate_scope_override", override.id);
    overrideKeys.add(key);
    if (override.requested_by_hash === override.approved_by_hash || override.expected_version < 1) {
      push("invalid_scope_override", override.id);
    }
  }

  const catalogIds = new Set(fixture.reference_catalogs.map((catalog) => catalog.id));
  const referenceKeys = new Set();
  for (const value of fixture.reference_values) {
    if (!catalogIds.has(value.catalog_id)) push("orphan_reference_value", value.id);
    const key = `${value.catalog_id}|${value.value_code}`;
    if (referenceKeys.has(key)) push("duplicate_reference_code", value.id);
    referenceKeys.add(key);
    const labels = Object.keys(value.localized_labels).sort().join("|");
    if (labels !== "ar|en|ur") push("reference_locale_drift", value.id);
    if (value.effective_until && Date.parse(value.effective_until) <= Date.parse(value.effective_from)) {
      push("invalid_reference_effective_window", value.id);
    }
  }

  const sequenceIds = new Set();
  const sequenceKeys = new Set();
  for (const sequence of fixture.number_sequences) {
    sequenceIds.add(sequence.id);
    if (sequenceKeys.has(sequence.sequence_key_hash)) push("duplicate_sequence_key", sequence.id);
    sequenceKeys.add(sequence.sequence_key_hash);
    if (!sequence.format_pattern.includes("{number}") || sequence.next_value < 1) {
      push("invalid_number_sequence", sequence.id);
    }
  }

  const allocationKeys = new Set();
  const renderedNumbers = new Set();
  const allocationValues = new Map();
  for (const allocation of fixture.number_allocations) {
    if (!sequenceIds.has(allocation.sequence_id)) push("orphan_number_allocation", allocation.id);
    if (allocationKeys.has(allocation.allocation_key_hash)) push("duplicate_allocation_key", allocation.id);
    if (renderedNumbers.has(`${allocation.sequence_id}|${allocation.rendered_number}`)) push("reused_rendered_number", allocation.id);
    allocationKeys.add(allocation.allocation_key_hash);
    renderedNumbers.add(`${allocation.sequence_id}|${allocation.rendered_number}`);
    const group = allocationValues.get(allocation.sequence_id) ?? [];
    group.push(allocation.allocated_value);
    allocationValues.set(allocation.sequence_id, group);
  }
  for (const sequence of fixture.number_sequences) {
    const values = (allocationValues.get(sequence.id) ?? []).sort((a, b) => a - b);
    if (!values.length || values.some((value, index) => index > 0 && value !== values[index - 1] + 1)
      || sequence.next_value <= values.at(-1)) {
      push("sequence_allocation_drift", sequence.id);
    }
  }

  for (const drift of fixture.drift_receipts) {
    const validity = Date.parse(drift.expires_at) - Date.parse(drift.observed_at);
    const expectedStatus = drift.expected_checksum === drift.observed_checksum ? "in_sync" : "drifted";
    if (!versionIds.has(drift.configuration_version_id) || validity <= 0 || validity > 1_800_000 || drift.status !== expectedStatus) {
      push("invalid_drift_evidence", drift.id);
    }
  }

  const aggregateIds = new Set([
    ...setIds,
    ...versionIds,
    ...fixture.reference_values.map((row) => row.id),
    ...fixture.number_allocations.map((row) => row.id),
    ...fixture.drift_receipts.map((row) => row.id),
    ...fixture.reconciliations.map((row) => row.id),
  ]);
  if (fixture.audit_receipts.some((receipt) => !aggregateIds.has(receipt.aggregate_id))) {
    push("orphan_configuration_audit_receipt", "Audit receipt has no governed aggregate.");
  }

  const expected = {
    configuration_set_count: fixture.configuration_sets.length,
    published_version_count: fixture.configuration_versions.filter((version) => version.status === "published").length,
    reference_value_count: fixture.reference_values.length,
    sequence_count: fixture.number_sequences.length,
    allocation_count: fixture.number_allocations.length,
    drift_receipt_count: fixture.drift_receipts.length,
  };
  const reconciliation = fixture.reconciliations[0];
  if (!reconciliation
    || Object.entries(expected).some(([key, value]) => reconciliation[key] !== value)
    || reconciliation.control_count !== 18
    || reconciliation.passed_control_count !== 18
    || reconciliation.blocking_item_count !== 0) {
    push("configuration_control_drift", "Configuration control totals do not match the evidence ledger.");
  }

  const controlNames = [
    "tenant_scope",
    "secret_boundary",
    "configuration_set_identity",
    "schema_bound_versions",
    "monotonic_version_history",
    "impact_before_approval",
    "maker_checker_publication",
    "single_published_version",
    "deterministic_scope_inheritance",
    "stable_reference_codes",
    "localized_reference_integrity",
    "effective_date_integrity",
    "sequence_key_identity",
    "atomic_monotonic_allocation",
    "no_number_reuse",
    "expiring_drift_evidence",
    "audit_receipt_linkage",
    "exact_control_totals",
  ];
  const blocking = issues.length;

  return {
    report_version: "configuration-master-data-center-v1",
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
  const fixturePath = process.argv[2] ?? new URL("./fixtures/configuration-center-sanitized-sample.json", import.meta.url);
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileConfigurationCenter(fixture), null, 2)}\n`);
}
