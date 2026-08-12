const expectedControls = new Set([
  "tenant_isolation", "sanitized_minimum_disclosure", "policy_version_monotonicity",
  "policy_actor_separation", "portfolio_version_integrity", "portfolio_owner_scope",
  "portfolio_evidence_verification", "publication_consent_and_expiry", "publication_actor_separation",
  "opportunity_provider_verification", "opportunity_fairness_review", "opportunity_actor_separation",
  "application_uniqueness", "application_window_integrity", "application_sequence_monotonicity",
  "placement_application_link", "placement_provider_evidence", "alumni_graduation_evidence",
  "alumni_contact_consent", "mentorship_safeguarding_and_expiry", "audit_receipt_linkage",
  "exact_control_totals",
]);

const checksum = /^[a-f0-9]{64}$/;
const forbiddenKeys = /(^|_)(name|email|phone|cnic|passport|address|narrative|salary|secret|password)$/i;

function hasForbidden(value) {
  if (!value || typeof value !== "object") return false;
  return Object.entries(value).some(([key, child]) => forbiddenKeys.test(key) || hasForbidden(child));
}

export function reconcileCareerAlumniCenter(fixture) {
  const reviewItems = [];
  const metadata = fixture.metadata ?? {};
  const groups = Array.isArray(fixture.evidence_groups) ? fixture.evidence_groups : [];
  const governance = fixture.governance ?? {};
  const controls = Array.isArray(fixture.controls) ? fixture.controls : [];
  const add = (issue_type, detail) => reviewItems.push({ issue_type, detail, blocking: true });

  if (hasForbidden(fixture)) add("direct_identifier_or_sensitive_outcome", "Fixture contains a direct identifier or sensitive career outcome.");
  if (!checksum.test(metadata.snapshot_checksum ?? "")) add("invalid_career_snapshot_checksum", "Snapshot checksum is missing or invalid.");
  if (groups.some((group) => group.tenant_id !== metadata.tenant_id)) add("cross_tenant_career_row", "Evidence group belongs to another tenant.");
  if (groups.some((group) => !Number.isInteger(group.count) || group.count < 0 || !checksum.test(group.checksum ?? ""))) {
    add("invalid_career_evidence_group", "Evidence group count or checksum is invalid.");
  }
  if (governance.policy_requested_by_hash === governance.policy_approved_by_hash) add("invalid_career_policy_approval", "Policy requester approved the same version.");
  if (!governance.portfolios_versioned_and_owner_scoped) add("invalid_portfolio_version_scope", "Portfolio ownership or version sequence is invalid.");
  if (!governance.portfolio_evidence_verified) add("unverified_portfolio_evidence", "Published portfolio contains unverified evidence.");
  if (!governance.publications_consent_bound_and_expiring) add("invalid_portfolio_publication", "Portfolio publication lacks active consent or bounded expiry.");
  if (!governance.publication_actor_separation) add("invalid_portfolio_publication_approval", "Portfolio owner approved the same publication.");
  if (!governance.providers_verified_and_fairness_reviewed) add("unverified_or_unfair_opportunity", "Opportunity provider or fairness evidence is incomplete.");
  if (!governance.opportunity_actor_separation) add("invalid_opportunity_approval", "Opportunity requester approved the same opportunity.");
  if (!governance.applications_unique_and_in_window) add("invalid_or_duplicate_application", "Application is duplicated or outside the approved window.");
  if (!governance.application_events_monotonic) add("invalid_application_sequence", "Application events are not strictly monotonic.");
  if (!governance.placements_application_and_provider_bound) add("orphan_or_unverified_placement", "Placement lacks a selected application or provider evidence.");
  if (!governance.alumni_graduation_and_consent_verified) add("invalid_alumni_transition", "Alumni transition lacks graduation evidence or active contact consent.");
  if (!governance.mentorships_safeguarded_and_expiring) add("unsafe_alumni_mentorship", "Mentorship lacks safeguarding, consent or bounded expiry.");
  if (!governance.audit_receipts_linked) add("orphan_career_audit_receipt", "Audit receipt does not resolve to a governed aggregate.");

  const controlCodes = new Set(controls.map((control) => control.code));
  if (controls.length !== 22 || [...expectedControls].some((code) => !controlCodes.has(code)) || controls.some((control) => control.passed !== true)) {
    add("career_control_total_drift", "The exact 22-control set is incomplete or failed.");
  }

  const evidenceRows = groups.reduce((total, group) => total + (Number.isInteger(group.count) ? group.count : 0), 0);
  if (evidenceRows !== 56) add("career_evidence_row_drift", `Expected 56 evidence rows, received ${evidenceRows}.`);

  return {
    report_version: "career-alumni-reconciliation-v1",
    generated_at: new Date().toISOString(),
    summary: {
      evidence_rows: evidenceRows,
      checks: 22,
      passed_checks: reviewItems.length === 0 ? 22 : Math.max(0, 22 - reviewItems.length),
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
  process.stdout.write(`${JSON.stringify(reconcileCareerAlumniCenter(fixture), null, 2)}\n`);
}
