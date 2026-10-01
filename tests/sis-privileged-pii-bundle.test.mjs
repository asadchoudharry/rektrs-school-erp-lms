import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import test from "node:test";

import { sealSisPiiBundle } from "../tools/legacy-migration/seal_sis_pii_bundle.mjs";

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
    sessions: [],
    classes: [],
    academic_sections: [],
    ignored_source_sections: [],
    students: [{ source_ref: "student-ref-1", student_number_hash: "pseudonymous-student" }],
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
      source_sessions: 0,
      planned_sessions: 0,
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
  const bundle = sealSisPiiBundle(plan, privilegedPayload(plan));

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
    () => sealSisPiiBundle(plan, payload),
    /Student coverage mismatch/,
  );
});

test("rejects enrollment mapping drift and requires one primary guardian", () => {
  const plan = approvedPlan();
  const drifted = privilegedPayload(plan);
  drifted.enrollments[0].student_source_ref = "other-student";
  assert.throws(
    () => sealSisPiiBundle(plan, drifted),
    /student reference drifted/,
  );

  const noPrimary = privilegedPayload(plan);
  noPrimary.student_guardians[0].is_primary = false;
  assert.throws(
    () => sealSisPiiBundle(plan, noPrimary),
    /exactly one primary guardian/,
  );
});

test("rejects a self-consistent PII payload bound to a different plan checksum", () => {
  const plan = approvedPlan();
  const payload = privilegedPayload(plan);
  payload.plan_checksum = "d".repeat(64);

  assert.throws(
    () => sealSisPiiBundle(plan, payload),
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
    () => sealSisPiiBundle(plan, crossed),
    /crosses household boundaries/,
  );

  const badDate = privilegedPayload(plan);
  badDate.students[0].date_of_birth = "2015-02-31";
  assert.throws(
    () => sealSisPiiBundle(plan, badDate),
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
    () => sealSisPiiBundle(plan, payload),
    /contact evidence maps to multiple guardian records/,
  );
});
