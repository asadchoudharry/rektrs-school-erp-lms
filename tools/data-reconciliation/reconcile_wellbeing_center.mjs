import { createHash } from "node:crypto";
import { readFile } from "node:fs/promises";

const hash = (value) => createHash("sha256").update(JSON.stringify(value)).digest("hex");
const directKey = /(?:^|_)(?:name|email|phone|cnic|passport|address|diagnosis|narrative|plaintext|password|secret|api[_-]?key|access[_-]?token|credential)(?:$|_)/i;
const directValue = /@[a-z0-9.-]+\.[a-z]{2,}/i;

function sensitiveEvidence(value, key = "") {
  if (!/(?:hash|checksum)$/i.test(key) && directKey.test(key)) return true;
  if (Array.isArray(value)) return value.some((item) => sensitiveEvidence(item, key));
  if (value && typeof value === "object") return Object.entries(value).some(([childKey, child]) => sensitiveEvidence(child, childKey));
  return typeof value === "string" && directValue.test(value);
}

export function reconcileWellbeingCenter(fixture) {
  const issues = [];
  const push = (issue_type, record_reference, severity = "blocking") => issues.push({ issue_type, record_reference, severity });
  const tenantId = fixture.metadata.tenant_id;
  const generatedAt = Date.parse(fixture.metadata.generated_at);
  const groups = [
    fixture.policy_versions,
    fixture.medical_profiles,
    fixture.consent_receipts,
    fixture.clinic_encounters,
    fixture.safeguarding_cases,
    fixture.safeguarding_events,
    fixture.behaviour_incidents,
    fixture.intervention_plans,
    fixture.intervention_reviews,
    fixture.disclosure_receipts,
    fixture.reconciliations,
    fixture.audit_receipts,
  ];
  const allRows = groups.flat();

  if (sensitiveEvidence(fixture)) push("direct_identifier_or_sensitive_narrative", "fixture");
  for (const row of allRows) {
    if (row.tenant_id !== tenantId) push("cross_tenant_wellbeing_row", row.id);
  }

  const versions = fixture.policy_versions.map((policy) => policy.version).sort((a, b) => a - b);
  const published = fixture.policy_versions.filter((policy) => policy.status === "published");
  if (versions.some((version, index) => version !== index + 1)) push("wellbeing_policy_version_gap", "policy_versions");
  if (published.length !== 1 || published[0]?.version !== Math.max(...versions)) push("invalid_published_wellbeing_policy", "policy_versions");
  for (const policy of fixture.policy_versions) {
    if (!policy.approved_by_hash || policy.requested_by_hash === policy.approved_by_hash) {
      push("wellbeing_policy_self_approval", policy.id);
    }
  }

  const profileIds = new Set();
  const profileStudents = new Set();
  for (const profile of fixture.medical_profiles) {
    profileIds.add(profile.id);
    if (profileStudents.has(profile.student_reference_hash)
      || profile.status !== "active"
      || Date.parse(profile.expires_at) <= generatedAt
      || !profile.profile_checksum
      || !profile.emergency_protocol_checksum) {
      push("invalid_medical_profile", profile.id);
    }
    profileStudents.add(profile.student_reference_hash);
  }

  const consentIds = new Set();
  const consentKeys = new Set();
  const activeClinicConsent = new Set();
  for (const consent of fixture.consent_receipts) {
    consentIds.add(consent.id);
    const key = `${consent.student_reference_hash}|${consent.purpose_code}|${consent.consent_checksum}`;
    if (consentKeys.has(key)) push("duplicate_wellbeing_consent", consent.id);
    consentKeys.add(key);
    const expiry = consent.expires_at ? Date.parse(consent.expires_at) : Number.POSITIVE_INFINITY;
    const validActive = consent.status === "active" && !consent.revoked_at && expiry > generatedAt;
    const validRevoked = consent.status === "revoked" && Boolean(consent.revoked_at);
    const validDeclined = consent.status === "declined" && !consent.revoked_at;
    if (!validActive && !validRevoked && !validDeclined) push("invalid_wellbeing_consent_state", consent.id);
    if (validActive && consent.purpose_code === "school_clinic_care") activeClinicConsent.add(consent.student_reference_hash);
  }

  const encounterIds = new Set();
  const encounterKeys = new Set();
  for (const encounter of fixture.clinic_encounters) {
    encounterIds.add(encounter.id);
    if (encounterKeys.has(encounter.encounter_key_hash)) push("duplicate_clinic_encounter", encounter.id);
    encounterKeys.add(encounter.encounter_key_hash);
    const authorized = activeClinicConsent.has(encounter.student_reference_hash)
      || (encounter.emergency_override && Boolean(encounter.emergency_protocol_checksum));
    if (!authorized) push("clinic_consent_or_emergency_evidence_missing", encounter.id);
    if (encounter.emergency_override && encounter.guardian_notification_status !== "emergency_contacted") {
      push("emergency_notification_missing", encounter.id);
    }
  }

  const caseIds = new Set();
  const caseKeys = new Set();
  const casesById = new Map();
  for (const wellbeingCase of fixture.safeguarding_cases) {
    caseIds.add(wellbeingCase.id);
    casesById.set(wellbeingCase.id, wellbeingCase);
    if (caseKeys.has(wellbeingCase.case_key_hash)) push("duplicate_safeguarding_case", wellbeingCase.id);
    caseKeys.add(wellbeingCase.case_key_hash);
    if (["high", "critical"].includes(wellbeingCase.risk_level) && !wellbeingCase.retention_hold) {
      push("safeguarding_retention_hold_missing", wellbeingCase.id);
    }
    if (wellbeingCase.status === "closed"
      && (!wellbeingCase.approved_closure_by_hash
        || wellbeingCase.opened_by_hash === wellbeingCase.approved_closure_by_hash)) {
      push("safeguarding_self_closure", wellbeingCase.id);
    }
  }

  const expectedTransitions = {
    opened: ["triaged"],
    triaged: ["referred", "monitoring"],
    referred: ["monitoring"],
    monitoring: ["closed"],
    closed: [],
  };
  const eventIds = new Set();
  const eventsByCase = new Map();
  for (const event of fixture.safeguarding_events) {
    eventIds.add(event.id);
    if (!caseIds.has(event.case_id)) push("orphan_safeguarding_event", event.id);
    const events = eventsByCase.get(event.case_id) ?? [];
    events.push(event);
    eventsByCase.set(event.case_id, events);
  }
  for (const wellbeingCase of fixture.safeguarding_cases) {
    const events = (eventsByCase.get(wellbeingCase.id) ?? []).sort((a, b) => a.sequence - b.sequence);
    if (events.length === 0
      || events[0].transition_code !== "opened"
      || events.some((event, index) => event.sequence !== index + 1)
      || events.some((event, index) => index > 0 && !expectedTransitions[events[index - 1].transition_code]?.includes(event.transition_code))) {
      push("invalid_safeguarding_event_sequence", wellbeingCase.id);
      continue;
    }
    const terminalState = events.at(-1).transition_code === "opened" ? "open" : events.at(-1).transition_code;
    if (terminalState !== wellbeingCase.status) push("safeguarding_case_state_drift", wellbeingCase.id);
    if (wellbeingCase.status === "closed" && events.at(-1).actor_hash !== wellbeingCase.approved_closure_by_hash) {
      push("safeguarding_closure_receipt_drift", wellbeingCase.id);
    }
  }

  const behaviourIds = new Set();
  const behaviourKeys = new Set();
  for (const incident of fixture.behaviour_incidents) {
    behaviourIds.add(incident.id);
    if (behaviourKeys.has(incident.incident_key_hash)) push("duplicate_behaviour_incident", incident.id);
    behaviourKeys.add(incident.incident_key_hash);
    if (!Number.isInteger(incident.points_delta) || incident.points_delta < -100 || incident.points_delta > 100) {
      push("invalid_behaviour_points", incident.id);
    }
    if (["medium", "high", "critical"].includes(incident.severity)
      && (!incident.reviewed_by_hash || incident.reviewed_by_hash === incident.reported_by_hash || incident.status !== "reviewed")) {
      push("behaviour_review_separation_failed", incident.id);
    }
  }

  const aggregateByType = {
    clinic: encounterIds,
    safeguarding: caseIds,
    behaviour: behaviourIds,
  };
  const planIds = new Set();
  const planKeys = new Set();
  const planById = new Map();
  for (const plan of fixture.intervention_plans) {
    planIds.add(plan.id);
    planById.set(plan.id, plan);
    if (planKeys.has(plan.plan_key_hash)) push("duplicate_intervention_plan", plan.id);
    planKeys.add(plan.plan_key_hash);
    if (!aggregateByType[plan.source_type]?.has(plan.source_id)) push("orphan_intervention_source", plan.id);
    if (!plan.approved_by_hash
      || plan.approved_by_hash === plan.requested_by_hash
      || Date.parse(plan.expires_at) <= generatedAt
      || !["active", "completed"].includes(plan.status)) {
      push("invalid_intervention_approval", plan.id);
    }
  }

  const reviewIds = new Set();
  const reviewsByPlan = new Map();
  for (const review of fixture.intervention_reviews) {
    reviewIds.add(review.id);
    if (!planIds.has(review.plan_id)) push("orphan_intervention_review", review.id);
    const reviews = reviewsByPlan.get(review.plan_id) ?? [];
    reviews.push(review);
    reviewsByPlan.set(review.plan_id, reviews);
  }
  for (const plan of fixture.intervention_plans) {
    const reviews = (reviewsByPlan.get(plan.id) ?? []).sort((a, b) => a.sequence - b.sequence);
    if (reviews.some((review, index) => review.sequence !== index + 1)) push("intervention_review_sequence_gap", plan.id);
    if (plan.status === "completed" && reviews.at(-1)?.outcome_code !== "completed") {
      push("intervention_completion_drift", plan.id);
    }
  }

  const disclosedAggregates = {
    clinic_encounter: encounterIds,
    safeguarding_case: caseIds,
    behaviour_incident: behaviourIds,
    intervention_plan: planIds,
    medical_profile: profileIds,
  };
  const disclosureIds = new Set();
  for (const disclosure of fixture.disclosure_receipts) {
    disclosureIds.add(disclosure.id);
    const expiry = Date.parse(disclosure.expires_at);
    if (!disclosedAggregates[disclosure.aggregate_type]?.has(disclosure.aggregate_id)) {
      push("orphan_wellbeing_disclosure", disclosure.id);
    }
    if (expiry <= generatedAt || expiry > generatedAt + 24 * 60 * 60 * 1000
      || disclosure.policy_checksum !== published[0]?.disclosure_rules_checksum) {
      push("invalid_wellbeing_disclosure", disclosure.id);
    }
  }

  const aggregateIds = new Set([
    ...fixture.policy_versions.map((row) => row.id),
    ...profileIds,
    ...consentIds,
    ...encounterIds,
    ...caseIds,
    ...eventIds,
    ...behaviourIds,
    ...planIds,
    ...reviewIds,
    ...disclosureIds,
    ...fixture.reconciliations.map((row) => row.id),
  ]);
  if (fixture.audit_receipts.some((receipt) => !aggregateIds.has(receipt.aggregate_id))) {
    push("orphan_wellbeing_audit_receipt", "audit_receipts");
  }

  const expected = {
    medical_profile_count: fixture.medical_profiles.length,
    consent_count: fixture.consent_receipts.length,
    clinic_encounter_count: fixture.clinic_encounters.length,
    safeguarding_case_count: fixture.safeguarding_cases.length,
    behaviour_incident_count: fixture.behaviour_incidents.length,
    intervention_plan_count: fixture.intervention_plans.length,
  };
  const reconciliation = fixture.reconciliations[0];
  if (!reconciliation
    || Object.entries(expected).some(([key, value]) => reconciliation[key] !== value)
    || reconciliation.control_count !== 19
    || reconciliation.passed_control_count !== 19
    || reconciliation.blocking_item_count !== 0) {
    push("wellbeing_control_total_drift", "reconciliation");
  }

  const controlNames = [
    "tenant_scope",
    "direct_identifier_boundary",
    "policy_version_identity",
    "policy_maker_checker",
    "medical_profile_integrity",
    "consent_state_and_expiry",
    "clinic_consent_or_emergency_override",
    "safeguarding_case_identity",
    "monotonic_safeguarding_events",
    "independent_case_closure",
    "behaviour_event_identity",
    "independent_behaviour_review",
    "bounded_behaviour_points",
    "intervention_source_linkage",
    "independent_plan_approval",
    "monotonic_plan_reviews",
    "purpose_limited_disclosure",
    "audit_receipt_linkage",
    "exact_control_totals",
  ];
  const blocking = issues.length;

  return {
    report_version: "student-wellbeing-reconciliation-v1",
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
  const fixturePath = process.argv[2] ?? new URL("./fixtures/wellbeing-center-sanitized-sample.json", import.meta.url);
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileWellbeingCenter(fixture), null, 2)}\n`);
}
