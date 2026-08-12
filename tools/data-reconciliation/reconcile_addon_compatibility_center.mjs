const expectedAddonCodes = new Set([
  "behaviour_records",
  "cbse_examination",
  "gmeet_live_class",
  "multi_branch",
  "online_course",
  "qr_code_attendance",
  "quick_fees_create",
  "thermal_print",
  "two_factor_authentication",
  "whatsapp_messaging",
  "zoom_live_class",
]);

const expectedControls = new Set([
  "tenant_isolation",
  "sanitized_source_evidence",
  "bundle_checksum_deduplication",
  "license_evidence_integrity",
  "authorized_addon_count",
  "version_manifest_integrity",
  "version_code_allowlist",
  "smart_school_compatibility",
  "target_release_compatibility",
  "database_contract_compatibility",
  "route_contract_compatibility",
  "permission_contract_compatibility",
  "dependency_contract_compatibility",
  "capability_mapping_completeness",
  "authoritative_context_protection",
  "collision_quarantine",
  "impact_preview_integrity",
  "activation_actor_separation",
  "activation_evidence_expiry",
  "upgrade_rehearsal_integrity",
  "rollback_checkpoint_integrity",
  "runtime_quarantine",
  "audit_receipt_linkage",
  "exact_control_totals",
]);

const checksum = /^[a-f0-9]{64}$/;
const forbiddenKeys = /(^|_)(name|email|phone|cnic|passport|address|narrative|salary|secret|password|token)$/i;

function hasForbidden(value) {
  if (!value || typeof value !== "object") return false;
  return Object.entries(value).some(([key, child]) => forbiddenKeys.test(key) || hasForbidden(child));
}

export function reconcileAddonCompatibilityCenter(fixture) {
  const reviewItems = [];
  const metadata = fixture.metadata ?? {};
  const groups = Array.isArray(fixture.evidence_groups) ? fixture.evidence_groups : [];
  const governance = fixture.governance ?? {};
  const controls = Array.isArray(fixture.controls) ? fixture.controls : [];
  const add = (issue_type, detail) => reviewItems.push({ issue_type, detail, blocking: true });

  if (hasForbidden(fixture)) add("direct_identifier_or_secret_material", "Fixture contains a direct identifier, credential or secret material.");
  if (!checksum.test(metadata.snapshot_checksum ?? "")) add("invalid_addon_snapshot_checksum", "Snapshot checksum is missing or invalid.");
  if (groups.some((group) => group.tenant_id !== metadata.tenant_id)) add("cross_tenant_addon_row", "Add-on evidence belongs to another tenant.");
  if (groups.some((group) => !Number.isInteger(group.count) || group.count < 0 || !checksum.test(group.checksum ?? ""))) {
    add("invalid_addon_evidence_group", "Add-on evidence count or checksum is invalid.");
  }

  const addonCodes = new Set(governance.authorized_addon_codes ?? []);
  if (addonCodes.size !== 11 || [...expectedAddonCodes].some((code) => !addonCodes.has(code))) {
    add("authorized_addon_inventory_drift", "The exact eleven authorized add-on codes are not present.");
  }
  if (!governance.bundle_checksum_deduplicated) add("duplicate_bundle_source", "Byte-identical bundle sources were counted more than once.");
  if (!governance.license_and_source_receipts_verified) add("unverified_addon_source", "Source or license evidence is not checksummed.");
  if (!governance.version_manifests_complete) add("invalid_addon_version_manifest", "At least one add-on version lacks a complete manifest.");
  if (!governance.compatibility_profiles_exact) add("invalid_addon_compatibility_profile", "Compatibility evidence is missing or does not match the target release.");
  if (!governance.capability_mappings_complete) add("incomplete_addon_capability_map", "At least one add-on capability lacks a target mapping.");
  if (!governance.authoritative_targets_never_overwritten) add("authoritative_target_overwrite", "A legacy add-on attempts to overwrite target bounded-context truth.");
  if (!governance.blocking_collisions_zero) add("blocking_addon_collision", "A schema, route, permission, dependency, provider or UI blocker remains open.");
  if (governance.activation_requested_by_hash === governance.activation_approved_by_hash) add("invalid_addon_activation_approval", "Activation requester approved the same request.");
  if (!governance.activation_previews_current_and_exact) add("stale_addon_activation_preview", "Activation impact or rollback evidence is stale or mismatched.");
  if (!governance.upgrade_rehearsals_balanced) add("invalid_addon_upgrade_rehearsal", "Upgrade rehearsal controls or snapshots are not balanced.");
  if (!governance.rollback_checkpoints_verified) add("invalid_addon_rollback_checkpoint", "Rollback checkpoint evidence is missing or invalid.");
  if (!governance.source_rehearsal_not_production) add("unsafe_addon_runtime_promotion", "Source-only evidence was promoted as production proof.");
  if (!governance.audit_receipts_linked) add("orphan_addon_audit_receipt", "Audit receipt does not resolve to a governed add-on aggregate.");

  const controlCodes = new Set(controls.map((control) => control.code));
  if (controls.length !== 24 || [...expectedControls].some((code) => !controlCodes.has(code)) || controls.some((control) => control.passed !== true)) {
    add("addon_control_total_drift", "The exact 24-control set is incomplete or failed.");
  }

  const evidenceRows = groups.reduce((total, group) => total + (Number.isInteger(group.count) ? group.count : 0), 0);
  if (evidenceRows !== 64) add("addon_evidence_row_drift", `Expected 64 evidence rows, received ${evidenceRows}.`);

  return {
    report_version: "addon-compatibility-reconciliation-v1",
    generated_at: new Date().toISOString(),
    summary: {
      evidence_rows: evidenceRows,
      checks: 24,
      passed_checks: reviewItems.length === 0 ? 24 : Math.max(0, 24 - reviewItems.length),
      blocking_items: reviewItems.length,
      ready_for_rehearsal: reviewItems.length === 0,
      ready_for_production: false,
    },
    control_totals: Object.fromEntries(groups.map((group) => [group.type, group.count])),
    review_items: reviewItems,
  };
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) {
  const { readFile } = await import("node:fs/promises");
  const fixture = JSON.parse(await readFile(process.argv[2], "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileAddonCompatibilityCenter(fixture), null, 2)}\n`);
}
