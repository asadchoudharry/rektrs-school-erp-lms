import { createHash } from "node:crypto";
import { readFile } from "node:fs/promises";

const hash = (value) => createHash("sha256").update(JSON.stringify(value)).digest("hex");
const directKey = /(?:^|_)(?:name|email|phone|cnic|passport|address|narrative|plaintext|password|secret|api[_-]?key|access[_-]?token|credential)(?:$|_)/i;
const directValue = /@[a-z0-9.-]+\.[a-z]{2,}/i;

function sensitiveEvidence(value, key = "") {
  if (!/(?:hash|checksum)$/i.test(key) && directKey.test(key)) return true;
  if (Array.isArray(value)) return value.some((item) => sensitiveEvidence(item, key));
  if (value && typeof value === "object") return Object.entries(value).some(([childKey, child]) => sensitiveEvidence(child, childKey));
  return typeof value === "string" && directValue.test(value);
}

export function reconcileFamilyEngagementCenter(fixture) {
  const issues = [];
  const push = (issue_type, record_reference, severity = "blocking") => issues.push({ issue_type, record_reference, severity });
  const tenantId = fixture.metadata.tenant_id;
  const generatedAt = Date.parse(fixture.metadata.generated_at);
  const groups = [
    fixture.policy_versions,
    fixture.guardian_authorities,
    fixture.requests,
    fixture.request_events,
    fixture.appointments,
    fixture.consent_campaigns,
    fixture.consent_receipts,
    fixture.complaints,
    fixture.appeals,
    fixture.resolution_receipts,
    fixture.reconciliations,
    fixture.audit_receipts,
  ];
  const allRows = groups.flat();

  if (sensitiveEvidence(fixture)) push("direct_identifier_or_family_narrative", "fixture");
  for (const row of allRows) {
    if (row.tenant_id !== tenantId) push("cross_tenant_family_row", row.id);
  }

  const policyVersions = fixture.policy_versions.map((row) => row.version).sort((a, b) => a - b);
  const publishedPolicies = fixture.policy_versions.filter((row) => row.status === "published");
  if (policyVersions.some((version, index) => version !== index + 1)
    || publishedPolicies.length !== 1
    || publishedPolicies[0]?.version !== Math.max(...policyVersions)) {
    push("invalid_family_policy_version", "policy_versions");
  }
  for (const policy of fixture.policy_versions) {
    if (!policy.approved_by_hash || policy.requested_by_hash === policy.approved_by_hash) {
      push("family_policy_self_approval", policy.id);
    }
  }
  const policy = publishedPolicies[0];

  const authorityIds = new Set();
  const authorityKeys = new Set();
  const authorities = new Map();
  for (const authority of fixture.guardian_authorities) {
    authorityIds.add(authority.id);
    authorities.set(authority.id, authority);
    if (authorityKeys.has(authority.authority_key_hash)) push("duplicate_guardian_authority", authority.id);
    authorityKeys.add(authority.authority_key_hash);
    if (authority.status !== "active" || authority.revoked_at || Date.parse(authority.expires_at) <= generatedAt
      || !Array.isArray(authority.allowed_purposes) || authority.allowed_purposes.length === 0) {
      push("invalid_guardian_authority_state", authority.id);
    }
  }

  const requestIds = new Set();
  const requestKeys = new Set();
  const requests = new Map();
  for (const request of fixture.requests) {
    requestIds.add(request.id);
    requests.set(request.id, request);
    if (requestKeys.has(request.request_key_hash)) push("duplicate_family_request", request.id);
    requestKeys.add(request.request_key_hash);
    const authority = authorities.get(request.authority_id);
    if (!authority || authority.student_reference_hash !== request.student_reference_hash
      || !authority.allowed_purposes.includes("submit_request")) {
      push("family_request_authority_mismatch", request.id);
    }
    const dueAt = Date.parse(request.sla_due_at);
    const submittedAt = Date.parse(request.submitted_at);
    if (!policy || dueAt !== submittedAt + policy.request_sla_hours * 60 * 60 * 1000) {
      push("family_request_sla_drift", request.id);
    }
  }

  const allowedTransitions = {
    submitted: ["triaged"],
    triaged: ["in_progress", "waiting_family"],
    waiting_family: ["in_progress"],
    in_progress: ["resolved", "rejected"],
    resolved: [],
    rejected: [],
  };
  const eventIds = new Set();
  const eventsByRequest = new Map();
  for (const event of fixture.request_events) {
    eventIds.add(event.id);
    if (!requestIds.has(event.request_id)) push("orphan_family_request_event", event.id);
    const events = eventsByRequest.get(event.request_id) ?? [];
    events.push(event);
    eventsByRequest.set(event.request_id, events);
  }
  for (const request of fixture.requests) {
    const events = (eventsByRequest.get(request.id) ?? []).sort((a, b) => a.sequence - b.sequence);
    if (events.length === 0 || events[0].transition_code !== "submitted"
      || events.some((event, index) => event.sequence !== index + 1)
      || events.some((event, index) => index > 0 && !allowedTransitions[events[index - 1].transition_code]?.includes(event.transition_code))
      || events.at(-1)?.transition_code !== request.status) {
      push("invalid_family_request_event_sequence", request.id);
    }
  }

  const appointmentIds = new Set();
  const appointmentKeys = new Set();
  const staffSlots = new Map();
  for (const appointment of fixture.appointments) {
    appointmentIds.add(appointment.id);
    if (appointmentKeys.has(appointment.appointment_key_hash)) push("duplicate_family_appointment", appointment.id);
    appointmentKeys.add(appointment.appointment_key_hash);
    const authority = authorities.get(appointment.authority_id);
    if (!authority || authority.student_reference_hash !== appointment.student_reference_hash
      || !authority.allowed_purposes.includes("book_appointment")) {
      push("family_appointment_authority_mismatch", appointment.id);
    }
    if (Date.parse(appointment.ends_at) <= Date.parse(appointment.starts_at)
      || (["confirmed", "declined"].includes(appointment.status) && !appointment.confirmation_checksum)) {
      push("invalid_family_appointment_state", appointment.id);
    }
    const slots = staffSlots.get(appointment.staff_reference_hash) ?? [];
    if (slots.some((slot) => Date.parse(slot.starts_at) < Date.parse(appointment.ends_at)
      && Date.parse(slot.ends_at) > Date.parse(appointment.starts_at))) {
      push("family_appointment_collision", appointment.id);
    }
    slots.push(appointment);
    staffSlots.set(appointment.staff_reference_hash, slots);
  }

  const campaignIds = new Set();
  const campaigns = new Map();
  const purposeVersions = new Map();
  for (const campaign of fixture.consent_campaigns) {
    campaignIds.add(campaign.id);
    campaigns.set(campaign.id, campaign);
    const versions = purposeVersions.get(campaign.purpose_code) ?? [];
    versions.push(campaign.version);
    purposeVersions.set(campaign.purpose_code, versions);
    if (campaign.status !== "published" || campaign.requested_by_hash === campaign.approved_by_hash
      || Date.parse(campaign.closes_at) <= Date.parse(campaign.opens_at)) {
      push("invalid_family_consent_campaign", campaign.id);
    }
  }
  for (const [purpose, versions] of purposeVersions) {
    versions.sort((a, b) => a - b);
    if (versions.some((version, index) => version !== index + 1)) push("family_consent_campaign_version_gap", purpose);
  }

  const consentIds = new Set();
  const consentKeys = new Set();
  for (const receipt of fixture.consent_receipts) {
    consentIds.add(receipt.id);
    const key = `${receipt.campaign_id}|${receipt.authority_id}|${receipt.student_reference_hash}`;
    if (consentKeys.has(key)) push("duplicate_family_consent", receipt.id);
    consentKeys.add(key);
    const campaign = campaigns.get(receipt.campaign_id);
    const authority = authorities.get(receipt.authority_id);
    const validWithdrawal = receipt.decision === "withdrawn" ? Boolean(receipt.withdrawn_at) : !receipt.withdrawn_at;
    if (!campaign || !authority || authority.student_reference_hash !== receipt.student_reference_hash
      || !authority.allowed_purposes.includes("decide_consent")
      || receipt.notice_checksum !== campaign.notice_checksum || !validWithdrawal) {
      push("invalid_family_consent_receipt", receipt.id);
    }
  }

  const complaintIds = new Set();
  const complaints = new Map();
  const complaintKeys = new Set();
  for (const complaint of fixture.complaints) {
    complaintIds.add(complaint.id);
    complaints.set(complaint.id, complaint);
    if (complaintKeys.has(complaint.complaint_key_hash)) push("duplicate_family_complaint", complaint.id);
    complaintKeys.add(complaint.complaint_key_hash);
    const authority = authorities.get(complaint.authority_id);
    if (!authority || authority.student_reference_hash !== complaint.student_reference_hash
      || !authority.allowed_purposes.includes("submit_complaint")
      || complaint.submitted_by_hash === complaint.investigator_hash) {
      push("invalid_independent_complaint_review", complaint.id);
    }
    if (!policy || Date.parse(complaint.sla_due_at) !== Date.parse(complaint.submitted_at) + policy.complaint_sla_hours * 60 * 60 * 1000) {
      push("family_complaint_sla_drift", complaint.id);
    }
  }

  const appealIds = new Set();
  const appealKeys = new Set();
  for (const appeal of fixture.appeals) {
    appealIds.add(appeal.id);
    if (appealKeys.has(appeal.appeal_key_hash)) push("duplicate_family_appeal", appeal.id);
    appealKeys.add(appeal.appeal_key_hash);
    const complaint = complaints.get(appeal.complaint_id);
    if (!complaint || complaint.status !== "decided" || appeal.reviewed_by_hash === complaint.investigator_hash
      || Date.parse(appeal.requested_at) > Date.parse(complaint.decided_at) + policy.appeal_window_days * 24 * 60 * 60 * 1000
      || Date.parse(appeal.decided_at) < Date.parse(appeal.requested_at)) {
      push("invalid_independent_family_appeal", appeal.id);
    }
  }

  const sourceSets = { request: requestIds, complaint: complaintIds };
  const sourceRows = { request: requests, complaint: complaints };
  const terminalStates = { request: ["resolved", "rejected"], complaint: ["decided", "closed"] };
  const resolutionIds = new Set();
  const resolutionKeys = new Set();
  for (const receipt of fixture.resolution_receipts) {
    resolutionIds.add(receipt.id);
    const key = `${receipt.source_type}|${receipt.source_id}`;
    if (resolutionKeys.has(key)) push("duplicate_family_resolution", receipt.id);
    resolutionKeys.add(key);
    const source = sourceRows[receipt.source_type]?.get(receipt.source_id);
    if (!sourceSets[receipt.source_type]?.has(receipt.source_id)
      || !terminalStates[receipt.source_type]?.includes(source?.status)
      || (receipt.family_ack_status === "acknowledged" && (!receipt.ack_checksum || !receipt.acknowledged_at))) {
      push("invalid_family_resolution_receipt", receipt.id);
    }
  }

  const aggregateIds = new Set([
    ...fixture.policy_versions.map((row) => row.id),
    ...authorityIds,
    ...requestIds,
    ...eventIds,
    ...appointmentIds,
    ...campaignIds,
    ...consentIds,
    ...complaintIds,
    ...appealIds,
    ...resolutionIds,
    ...fixture.reconciliations.map((row) => row.id),
  ]);
  if (fixture.audit_receipts.some((receipt) => !aggregateIds.has(receipt.aggregate_id))) {
    push("orphan_family_audit_receipt", "audit_receipts");
  }

  const expected = {
    authority_count: fixture.guardian_authorities.length,
    request_count: fixture.requests.length,
    appointment_count: fixture.appointments.length,
    campaign_count: fixture.consent_campaigns.length,
    consent_receipt_count: fixture.consent_receipts.length,
    complaint_count: fixture.complaints.length,
    appeal_count: fixture.appeals.length,
    resolution_count: fixture.resolution_receipts.length,
  };
  const reconciliation = fixture.reconciliations[0];
  if (!reconciliation || Object.entries(expected).some(([key, value]) => reconciliation[key] !== value)
    || reconciliation.control_count !== 20 || reconciliation.passed_control_count !== 20
    || reconciliation.blocking_item_count !== 0) {
    push("family_engagement_control_total_drift", "reconciliation");
  }

  const controlNames = [
    "tenant_scope",
    "direct_identifier_boundary",
    "policy_version_identity",
    "policy_maker_checker",
    "guardian_authority_identity",
    "child_and_purpose_scope",
    "authority_expiry_and_revocation",
    "request_idempotency",
    "monotonic_request_events",
    "server_owned_sla",
    "appointment_collision",
    "appointment_confirmation",
    "consent_campaign_version",
    "independent_campaign_approval",
    "consent_notice_binding",
    "consent_withdrawal_truth",
    "independent_complaint_review",
    "independent_appeal_and_window",
    "resolution_acknowledgement",
    "exact_control_totals",
  ];
  const blocking = issues.length;

  return {
    report_version: "family-engagement-reconciliation-v1",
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
  const fixturePath = process.argv[2] ?? new URL("./fixtures/family-engagement-center-sanitized-sample.json", import.meta.url);
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileFamilyEngagementCenter(fixture), null, 2)}\n`);
}
