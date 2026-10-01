import assert from "node:assert/strict";
import { createHash, createHmac } from "node:crypto";
import test from "node:test";

import { sealSisPiiBundle } from "../tools/legacy-migration/seal_sis_pii_bundle.mjs";

const PSEUDONYMIZATION_KEY = "test-pseudonymization-key-0123456789abcdef";

function canonicalJson(value) {
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(",")}]`;
  if (value !== null && typeof value === "object") {
    return `{${Object.entries(value)
      .sort(([left], [right]) => left.localeCompare(right))
      .map(([key, child]) => `${JSON.stringify(key)}:${canonicalJson(child)}`)
      .join(",")}}`;
  }
  return JSON.stringify(value);
}

function checksum(value) {
  return createHash("sha256").update(canonicalJson(value)).digest("hex");
}

function pseudonym(namespace, value) {
  return createHmac("sha256", PSEUDONYMIZATION_KEY)
    .update(namespace + "\u0000" + String(value))
    .digest("hex");
}

function approvedPlan() {
  const core = {
    plan_version: "sis-import-plan-v1",
    source_system: "smart_school_7_2",
    source_sha256: "a".repeat(64),
    projection_checksum: "b".repeat(64),
    mapping_checksum: "c".repeat(64),
    contains_direct_identifiers: false,
    target_context: {
      tenant_id: "11111111-1111-4111-8111-111111111111",
      institution_id: "22222222-2222-4222-8222-222222222222",
      campus_id: "33333333-3333-4333-8333-333333333333",
    },
    academic_program: { code: "SCHOOL", name: "School", kind: "school", status: "active" },
    sessions: [{
      source_ref: "session-ref-1",
      target: {
        code: "2026-27",
        name: "2026-27",
        starts_on: "2026-04-01",
        ends_on: "2027-03-31",
        status: "active",
        is_current: true,
      },
    }],
    classes: [],
    academic_sections: [],
    ignored_source_sections: [],
    students: [{ source_ref: "student-ref-1", student_number_hash: pseudonym("student-number", "LEGACY-001") }],
    enrollments: [{
      source_ref: "enrollment-ref-1",
      student_source_ref: "student-ref-1",
      source_session_ref: "session-ref-1",
      target_session_code: "2026-27",
      source_class_ref: "class-ref-1",
      source_section_ref: "section-ref-1",
      target_section_key: "G1:A",
      status: "active",
    }],
    control_totals: {
      source_sessions: 1,
      planned_sessions: 1,
      source_classes: 0,
      planned_classes: 0,
      source_class_sections: 0,
      planned_academic_sections: 0,
      ignored_standalone_sections: 0,
      source_students: 1,
      planned_students: 1,
      source_enrollments: 1,
      planned_enrollments: 1,
    },
    structural_plan_valid: true,
    requires_privileged_pii_execution: true,
  };
  return { ...core, plan_checksum: checksum(core) };
}

function refreshPlanChecksum(plan) {
  const core = { ...plan };
  delete core.plan_checksum;
  plan.plan_checksum = checksum(core);
  return plan;
}

function privilegedPayload(plan) {
  return {
    schema_version: 1,
    source_system: "smart_school_7_2",
    source_sha256: plan.source_sha256,
    plan_checksum: plan.plan_checksum,
    households: [{
      source_ref: "household-ref-1",
      display_name: "Example Family",
      primary_language: "en",
      status: "active",
    }],
    guardians: [{
      source_ref: "guardian-ref-1",
      household_source_ref: "household-ref-1",
      given_name: "Example",
      family_name: "Guardian",
      email: " GUARDIAN@example.test ",
      phone: "+92 300 0000000",
      status: "active",
    }],
    students: [{
      source_ref: "student-ref-1",
      household_source_ref: "household-ref-1",
      student_number: "LEGACY-001",
      given_name: "Example",
      middle_name: null,
      family_name: "Learner",
      date_of_birth: "2015-05-20",
      gender: "female",
      email: "LEARNER@example.test",
      phone: null,
      admitted_on: "2026-04-01",
      status: "active",
    }],
    student_guardians: [{
      student_source_ref: "student-ref-1",
      guardian_source_ref: "guardian-ref-1",
      relationship: "guardian",
      is_primary: true,
      has_financial_responsibility: true,
      can_pick_up: true,
    }],
    enrollments: [{
      source_ref: "enrollment-ref-1",
      student_source_ref: "student-ref-1",
      roll_number: "17",
      status: "active",
      started_on: "2026-04-01",
      ended_on: null,
    }],
  };
}

test("seals a direct-identifier bundle against the exact approved privacy-safe plan", () => {
  const plan = approvedPlan();
  const bundle = sealSisPiiBundle(plan, privilegedPayload(plan), PSEUDONYMIZATION_KEY);

  assert.equal(bundle.bundle_version, "sis-pii-bundle-v1");
  assert.equal(bundle.contains_direct_identifiers, true);
  assert.equal(bundle.handling_classification, "restricted-production-pii");
  assert.equal(bundle.guardians[0].email, "guardian@example.test");
  assert.equal(bundle.guardians[0].phone, "+923000000000");
  assert.match(bundle.guardians[0].email_hash, /^[a-f0-9]{64}$/);
  assert.match(bundle.students[0].student_identity_hash, /^[a-f0-9]{64}$/);
  assert.equal(bundle.enrollments[0].target_session_code, "2026-27");
  assert.equal(bundle.enrollments[0].target_section_key, "G1:A");
  assert.match(bundle.bundle_checksum, /^[a-f0-9]{64}$/);
});

test("rejects student coverage drift from the approved plan", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].source_ref = "unexpected-student";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /Student coverage mismatch/,
  );
});

test("rejects enrollment mapping drift and requires one primary guardian", () => {
  const plan = approvedPlan();
  const drifted = privilegedPayload(plan);
  drifted.enrollments[0].student_source_ref = "other-student";
  assert.throws(
    () => sealSisPiiBundle(plan, drifted, PSEUDONYMIZATION_KEY),
    /student reference drifted/,
  );

  const noPrimary = privilegedPayload(plan);
  noPrimary.student_guardians[0].is_primary = false;
  assert.throws(
    () => sealSisPiiBundle(plan, noPrimary, PSEUDONYMIZATION_KEY),
    /exactly one primary guardian/,
  );
});

test("rejects a self-consistent PII payload bound to a different plan checksum", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.plan_checksum = "d".repeat(64);

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /not bound to the approved plan checksum/,
  );
});


test("rejects cross-household guardian links and impossible calendar dates", () => {
  const plan = approvedPlan();
  const crossed = privilegedPayload(plan);
  crossed.households.push({
    source_ref: "household-ref-2",
    display_name: "Other Family",
    primary_language: "en",
    status: "active",
  });
  crossed.guardians[0].household_source_ref = "household-ref-2";
  assert.throws(
    () => sealSisPiiBundle(plan, crossed, PSEUDONYMIZATION_KEY),
    /crosses household boundaries/,
  );

  const badDate = privilegedPayload(plan);
  badDate.students[0].date_of_birth = "2015-02-31";
  assert.throws(
    () => sealSisPiiBundle(plan, badDate, PSEUDONYMIZATION_KEY),
    /real calendar date/,
  );
});

test("rejects ambiguous guardian contact ownership", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.guardians.push({
    source_ref: "guardian-ref-2",
    household_source_ref: "household-ref-1",
    given_name: "Second",
    family_name: "Guardian",
    email: "guardian@example.test",
    phone: "+92 301 0000000",
    status: "active",
  });

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /contact evidence maps to multiple guardian records/,
  );
});


test("rejects student PII that is assigned to the wrong approved pseudonymous identity", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].student_number = "LEGACY-999";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /does not match its approved pseudonymous student-number binding/,
  );
});

test("rejects non-boolean guardian permissions instead of coercing them to true", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.student_guardians[0].can_pick_up = 0;

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /can_pick_up must be a boolean when provided/,
  );
});

test("rejects unlinked guardian and household PII", () => {
  const plan = approvedPlan();
  const extraGuardian = privilegedPayload(plan);
  extraGuardian.guardians.push({
    source_ref: "guardian-ref-extra",
    household_source_ref: "household-ref-1",
    given_name: "Unlinked",
    family_name: "Guardian",
    email: "unlinked@example.test",
    phone: null,
    status: "active",
  });
  assert.throws(
    () => sealSisPiiBundle(plan, extraGuardian, PSEUDONYMIZATION_KEY),
    /is not linked to any approved student/,
  );

  const extraHousehold = privilegedPayload(plan);
  extraHousehold.households.push({
    source_ref: "household-ref-extra",
    display_name: "Unlinked Family",
    primary_language: "en",
    status: "active",
  });
  assert.throws(
    () => sealSisPiiBundle(plan, extraHousehold, PSEUDONYMIZATION_KEY),
    /is not linked to any approved student/,
  );
});

test("rejects an enrollment that ends before it starts", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.enrollments[0].ended_on = "2026-03-31";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /ended_on cannot be earlier than started_on/,
  );
});


test("rejects ended dates on active enrollments", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.enrollments[0].ended_on = "2026-05-01";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /must be null for an active enrollment/,
  );
});

test("rejects enrollment start dates outside the approved academic session", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.enrollments[0].started_on = "2026-03-31";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /started_on must fall within the approved academic session/,
  );
});

test("rejects unsupported student lifecycle statuses", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].status = "suspended";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /status must be one of active, withdrawn, graduated, inactive/,
  );
});

test("rejects a non-active student when the approved plan contains an active enrollment", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].status = "withdrawn";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /must be active while an approved active enrollment exists/,
  );
});

test("rejects two active enrollments for the same student and academic session", () => {
  const plan = approvedPlan();
  plan.enrollments.push({
    ...plan.enrollments[0],
    source_ref: "enrollment-ref-2",
  });
  plan.control_totals.source_enrollments = 2;
  plan.control_totals.planned_enrollments = 2;
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.enrollments.push({
    source_ref: "enrollment-ref-2",
    student_source_ref: "student-ref-1",
    roll_number: "18",
    status: "active",
    started_on: "2026-04-01",
    ended_on: null,
  });

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /student\/session collision requires reconciliation/,
  );
});

test("rejects duplicate active roll numbers in the same session and section", () => {
  const plan = approvedPlan();
  plan.students.push({
    source_ref: "student-ref-2",
    student_number_hash: pseudonym("student-number", "LEGACY-002"),
  });
  plan.enrollments.push({
    ...plan.enrollments[0],
    source_ref: "enrollment-ref-2",
    student_source_ref: "student-ref-2",
  });
  plan.control_totals.source_students = 2;
  plan.control_totals.planned_students = 2;
  plan.control_totals.source_enrollments = 2;
  plan.control_totals.planned_enrollments = 2;
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students.push({
    source_ref: "student-ref-2",
    household_source_ref: "household-ref-1",
    student_number: "LEGACY-002",
    given_name: "Second",
    middle_name: null,
    family_name: "Learner",
    date_of_birth: "2015-06-20",
    gender: "male",
    email: "second.learner@example.test",
    phone: null,
    admitted_on: "2026-04-01",
    status: "active",
  });
  payload.student_guardians.push({
    student_source_ref: "student-ref-2",
    guardian_source_ref: "guardian-ref-1",
    relationship: "guardian",
    is_primary: true,
    has_financial_responsibility: true,
    can_pick_up: true,
  });
  payload.enrollments.push({
    source_ref: "enrollment-ref-2",
    student_source_ref: "student-ref-2",
    roll_number: "17",
    status: "active",
    started_on: "2026-04-01",
    ended_on: null,
  });

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /roll-number collision requires reconciliation/,
  );
});

test("rejects future student birth dates", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].date_of_birth = "2999-01-01";
  payload.students[0].admitted_on = "2999-02-01";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /date_of_birth must be before today/,
  );
});

test("rejects withdrawn students without a closed prior enrollment", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students[0].status = "withdrawn";
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = null;

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /withdrawn but has no closed prior enrollment/,
  );
});

test("accepts a withdrawn student when the prior enrollment is closed", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students[0].status = "withdrawn";
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = "2026-05-01";

  const bundle = sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY);
  assert.equal(bundle.students[0].status, "withdrawn");
  assert.equal(bundle.enrollments[0].ended_on, "2026-05-01");
});

test("rejects enrollments that start before student admission", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.students[0].admitted_on = "2026-04-02";
  payload.enrollments[0].started_on = "2026-04-01";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /admitted_on cannot be later than the earliest enrollment start/,
  );
});

test("rejects graduated students without a closed prior enrollment", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students[0].status = "graduated";
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = null;

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /graduated but has no closed prior enrollment/,
  );
});

test("accepts a graduated student with closed prior enrollment history", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students[0].status = "graduated";
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = "2027-03-31";

  const bundle = sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY);
  assert.equal(bundle.students[0].status, "graduated");
  assert.equal(bundle.enrollments[0].ended_on, "2027-03-31");
});

test("rejects active students without an approved active enrollment", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = "2026-05-01";

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /is active but has no approved active enrollment/,
  );
});

test("rejects any historical enrollment without an end date", () => {
  const plan = approvedPlan();
  plan.enrollments[0].status = "historical";
  refreshPlanChecksum(plan);

  const payload = privilegedPayload(plan);
  payload.students[0].status = "inactive";
  payload.enrollments[0].status = "historical";
  payload.enrollments[0].ended_on = null;

  assert.throws(
    () => sealSisPiiBundle(plan, payload, PSEUDONYMIZATION_KEY),
    /historical enrollment .* without ended_on/,
  );
});

