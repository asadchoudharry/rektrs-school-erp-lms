import { createHash } from "node:crypto";
import { pathToFileURL } from "node:url";
import { readFile } from "node:fs/promises";

const forbiddenKeys = new Set([
  "email",
  "phone",
  "name",
  "raw_payload",
  "access_token",
  "secret",
  "key_material",
]);

const hash = (value) => createHash("sha256").update(String(value)).digest("hex");
const isHash = (value) => typeof value === "string" && /^[a-f0-9]{64}$/.test(value);

function hasForbiddenKey(value) {
  if (Array.isArray(value)) return value.some(hasForbiddenKey);
  if (!value || typeof value !== "object") return false;
  return Object.entries(value).some(([key, nested]) => forbiddenKeys.has(key) || hasForbiddenKey(nested));
}

function push(items, issueType, recordId, detail) {
  items.push({ issue_type: issueType, record_id: recordId, detail });
}

export function reconcilePlatformSecurity(fixture) {
  const reviewItems = [];
  const tenantId = fixture.tenant_id;
  const groups = [
    fixture.policies,
    fixture.rights_requests,
    fixture.key_rotations,
    fixture.vendor_assessments,
    fixture.findings,
    fixture.attestations,
    fixture.audit_receipts,
  ];
  const allRows = groups.flat();

  if (hasForbiddenKey(fixture)) {
    push(reviewItems, "direct_identifier_or_secret", "fixture", "Direct identity or secret material is forbidden.");
  }
  for (const row of allRows) {
    if (row.tenant_id !== tenantId) {
      push(reviewItems, "tenant_mismatch", row.id, "Record does not belong to the reconciliation tenant.");
    }
  }

  const sortedVersions = [...fixture.policies].sort((a, b) => a.version - b.version);
  sortedVersions.forEach((policy, index) => {
    if (policy.version !== index + 1) {
      push(reviewItems, "non_monotonic_policy", policy.id, "Security policy versions must be contiguous.");
    }
    if (policy.status === "approved" && policy.requested_by_hash === policy.approved_by_hash) {
      push(reviewItems, "policy_self_approval", policy.id, "Policy maker and checker must differ.");
    }
  });

  const dueDays = { GDPR: 30, UK_GDPR: 30, CCPA: 45, PDPL_SA: 30, PDPA_PK: 30 };
  for (const request of fixture.rights_requests) {
    if (!isHash(request.subject_reference_hash)) {
      push(reviewItems, "invalid_subject_reference", request.id, "Subject reference must be pseudonymous.");
    }
    const expectedDue = new Date(request.received_at);
    expectedDue.setUTCDate(expectedDue.getUTCDate() + dueDays[request.jurisdiction]);
    if (new Date(request.due_at).toISOString() !== expectedDue.toISOString()) {
      push(reviewItems, "rights_deadline_drift", request.id, "Jurisdiction deadline is not server-derived.");
    }
    if (request.status !== "pending_review" && request.requested_by_hash === request.decided_by_hash) {
      push(reviewItems, "rights_self_decision", request.id, "Rights request maker and checker must differ.");
    }
  }

  for (const rotation of fixture.key_rotations) {
    if (rotation.current_version_checksum === rotation.target_version_checksum) {
      push(reviewItems, "key_version_not_changed", rotation.id, "Rotation target must differ from the current version.");
    }
    if (rotation.status === "approved_for_execution" && rotation.requested_by_hash === rotation.approved_by_hash) {
      push(reviewItems, "key_self_approval", rotation.id, "Key rotation maker and checker must differ.");
    }
    if (rotation.status === "executed") {
      push(reviewItems, "unverified_key_execution", rotation.id, "Source rehearsal cannot claim provider execution.");
    }
  }

  for (const vendor of fixture.vendor_assessments) {
    const risk = vendor.critical_finding_count > 0
      ? "critical"
      : vendor.high_finding_count > 0
        ? "high"
        : vendor.medium_finding_count > 0
          ? "medium"
          : "low";
    const status = risk === "critical" ? "blocked" : risk === "high" ? "approved_with_conditions" : "approved";
    if (vendor.residual_risk !== risk || vendor.status !== status) {
      push(reviewItems, "vendor_risk_mismatch", vendor.id, "Vendor risk or approval state was not server-derived.");
    }
  }

  const validTransitions = {
    detected: ["open"],
    open: ["triaged"],
    triaged: ["mitigated", "risk_accepted"],
    mitigated: ["resolved"],
    risk_accepted: ["resolved"],
    resolved: [],
  };
  for (const finding of fixture.findings) {
    for (const event of finding.events) {
      if (!validTransitions[event.from_status]?.includes(event.to_status)) {
        push(reviewItems, "invalid_finding_timeline", finding.id, "Finding lifecycle contains an invalid transition.");
      }
      if (
        ["critical", "high"].includes(finding.severity)
        && event.to_status === "resolved"
        && event.actor_hash === finding.owner_hash
      ) {
        push(reviewItems, "finding_self_resolution", finding.id, "High-impact finding owner cannot verify resolution.");
      }
    }
  }

  for (const attestation of fixture.attestations) {
    if (attestation.passed_control_count > attestation.control_count) {
      push(reviewItems, "invalid_attestation_totals", attestation.id, "Passed controls exceed total controls.");
      continue;
    }
    const expectedStatus = attestation.passed_control_count === attestation.control_count
      && attestation.exception_count === 0
        ? "attested"
        : "conditional";
    if (attestation.status !== expectedStatus) {
      push(reviewItems, "attestation_status_drift", attestation.id, "Attestation status conflicts with exact control totals.");
    }
  }

  const aggregateIds = new Set([
    ...fixture.policies,
    ...fixture.rights_requests,
    ...fixture.key_rotations,
    ...fixture.vendor_assessments,
    ...fixture.findings,
    ...fixture.attestations,
  ].map((row) => row.id));
  for (const receipt of fixture.audit_receipts) {
    if (!aggregateIds.has(receipt.aggregate_id)) {
      push(reviewItems, "orphan_audit_receipt", receipt.id, "Audit receipt does not resolve to a governed aggregate.");
    }
  }

  const controls = [
    ["tenant_isolation", !reviewItems.some((item) => item.issue_type === "tenant_mismatch")],
    ["privacy_minimization", !reviewItems.some((item) => item.issue_type === "direct_identifier_or_secret")],
    ["policy_sequence", !reviewItems.some((item) => item.issue_type === "non_monotonic_policy")],
    ["policy_dual_control", !reviewItems.some((item) => item.issue_type === "policy_self_approval")],
    ["rights_pseudonymity", !reviewItems.some((item) => item.issue_type === "invalid_subject_reference")],
    ["rights_deadlines", !reviewItems.some((item) => item.issue_type === "rights_deadline_drift")],
    ["rights_dual_control", !reviewItems.some((item) => item.issue_type === "rights_self_decision")],
    ["key_version_change", !reviewItems.some((item) => item.issue_type === "key_version_not_changed")],
    ["key_dual_control", !reviewItems.some((item) => item.issue_type === "key_self_approval")],
    ["key_runtime_truth", !reviewItems.some((item) => item.issue_type === "unverified_key_execution")],
    ["vendor_risk_derivation", !reviewItems.some((item) => item.issue_type === "vendor_risk_mismatch")],
    ["finding_lifecycle", !reviewItems.some((item) => item.issue_type === "invalid_finding_timeline")],
    ["finding_dual_control", !reviewItems.some((item) => item.issue_type === "finding_self_resolution")],
    ["attestation_totals", !reviewItems.some((item) => item.issue_type === "invalid_attestation_totals")],
    ["attestation_status", !reviewItems.some((item) => item.issue_type === "attestation_status_drift")],
    ["audit_linkage", !reviewItems.some((item) => item.issue_type === "orphan_audit_receipt")],
    ["source_target_totals", allRows.length === fixture.expected_source_rows],
    ["production_truth", fixture.ready_for_production === false],
  ];

  const passedChecks = controls.filter(([, passed]) => passed).length;
  return {
    report_version: "phase-2-platform-security-v1",
    generated_from_checksum: hash(JSON.stringify(fixture)),
    summary: {
      source_rows: fixture.expected_source_rows,
      target_rows: allRows.length,
      checks: controls.length,
      passed_checks: passedChecks,
      blocking_items: reviewItems.length,
      policies: fixture.policies.length,
      rights_requests: fixture.rights_requests.length,
      key_rotations: fixture.key_rotations.length,
      vendor_assessments: fixture.vendor_assessments.length,
      findings: fixture.findings.length,
      attestations: fixture.attestations.length,
      audit_receipts: fixture.audit_receipts.length,
      ready_for_rehearsal: reviewItems.length === 0 && passedChecks === controls.length,
      ready_for_production: false,
    },
    controls: controls.map(([control, passed]) => ({ control, passed })),
    review_items: reviewItems,
  };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const fixture = JSON.parse(await readFile(process.argv[2], "utf8"));
  process.stdout.write(`${JSON.stringify(reconcilePlatformSecurity(fixture), null, 2)}\n`);
}
