import assert from "node:assert/strict";
import test from "node:test";
import { projectSisRehearsalSql } from "../tools/legacy-migration/project_sis_rehearsal.mjs";
import { compileSisImportPlan } from "../tools/legacy-migration/compile_sis_import_plan.mjs";

const key = "test-pseudonymization-key-0123456789-abcdef";

const sql = `-- phpMyAdmin SQL Dump
INSERT INTO \`sessions\` (\`id\`, \`session\`) VALUES
(21, '2026-27');
INSERT INTO \`classes\` (\`id\`, \`class\`) VALUES
(6, 'Grade 6');
INSERT INTO \`sections\` (\`id\`, \`section\`) VALUES
(1, 'A'), (2, 'Unused');
INSERT INTO \`class_sections\` (\`id\`, \`class_id\`, \`section_id\`) VALUES
(9, 6, 1);
INSERT INTO \`students\` (\`id\`, \`admission_no\`, \`firstname\`, \`email\`, \`mobileno\`, \`is_active\`) VALUES
(63, 'ADM-001', 'Alice', 'alice@example.test', '0500000000', 'yes');
INSERT INTO \`student_session\` (\`id\`, \`session_id\`, \`student_id\`, \`class_id\`, \`section_id\`, \`is_leave\`, \`is_alumni\`) VALUES
(88, 21, 63, 6, 1, 0, 0);
INSERT INTO \`sch_settings\` (\`id\`, \`session_id\`, \`start_month\`) VALUES
(1, 21, 4);
`;

function fixture() {
  const projection = projectSisRehearsalSql(sql, key);
  const mapping = {
    schema_version: 1,
    source_sha256: projection.projection_metadata.source_sha256,
    target_context: {
      tenant_id: "10000000-0000-7000-8000-000000000001",
      institution_id: "20000000-0000-7000-8000-000000000001",
      campus_id: "30000000-0000-7000-8000-000000000001",
    },
    academic_program: {
      code: "SCHOOL",
      name: "General School",
      kind: "school",
      status: "active",
    },
    sessions: [
      {
        source_ref: projection.sessions[0].id,
        target: {
          code: "2026-27",
          name: "2026-27",
          starts_on: "2026-04-01",
          ends_on: "2027-03-31",
          status: "active",
          is_current: true,
        },
      },
    ],
    classes: [
      {
        source_ref: projection.classes[0].id,
        target: {
          code: "G06",
          name: "Grade 6",
          sequence: 6,
          status: "active",
        },
      },
    ],
    class_sections: [
      {
        source_ref: projection.class_sections[0].id,
        target: {
          code: "A",
          name: "Section A",
          capacity: 40,
          status: "active",
        },
      },
    ],
    ignored_section_refs: [projection.sections[1].id],
  };
  return { projection, mapping };
}

test("SIS import plan binds every structural source row to explicit target semantics", () => {
  const { projection, mapping } = fixture();
  const plan = compileSisImportPlan(projection, mapping);

  assert.equal(plan.plan_version, "sis-import-plan-v1");
  assert.equal(plan.contains_direct_identifiers, false);
  assert.equal(plan.structural_plan_valid, true);
  assert.equal(plan.requires_privileged_pii_execution, true);
  assert.equal(plan.control_totals.source_sessions, 1);
  assert.equal(plan.control_totals.planned_sessions, 1);
  assert.equal(plan.control_totals.source_classes, 1);
  assert.equal(plan.control_totals.planned_classes, 1);
  assert.equal(plan.control_totals.source_class_sections, 1);
  assert.equal(plan.control_totals.planned_academic_sections, 1);
  assert.equal(plan.control_totals.ignored_standalone_sections, 1);
  assert.equal(plan.control_totals.source_students, 1);
  assert.equal(plan.control_totals.planned_students, 1);
  assert.equal(plan.control_totals.source_enrollments, 1);
  assert.equal(plan.control_totals.planned_enrollments, 1);
  assert.equal(plan.sessions[0].target.is_current, true);
  assert.equal(plan.enrollments[0].target_session_code, "2026-27");
  assert.equal(plan.enrollments[0].target_section_key, "G06:A");
  assert.match(plan.projection_checksum, /^[a-f0-9]{64}$/);
  assert.match(plan.mapping_checksum, /^[a-f0-9]{64}$/);
  assert.match(plan.plan_checksum, /^[a-f0-9]{64}$/);

  const serialized = JSON.stringify(plan);
  for (const directValue of [
    "ADM-001",
    "Alice",
    "alice@example.test",
    "0500000000",
  ]) {
    assert.equal(serialized.includes(directValue), false);
  }
});

test("SIS import plan is deterministic for the same projection and mapping", () => {
  const { projection, mapping } = fixture();
  const first = compileSisImportPlan(projection, mapping);
  const second = compileSisImportPlan(
    structuredClone(projection),
    structuredClone(mapping),
  );
  assert.deepEqual(first, second);
});

test("SIS import plan fails closed on source-fingerprint drift", () => {
  const { projection, mapping } = fixture();
  mapping.source_sha256 = "0".repeat(64);
  assert.throws(
    () => compileSisImportPlan(projection, mapping),
    /not bound to this Smart School source fingerprint/,
  );
});

test("SIS import plan requires complete class mapping coverage", () => {
  const { projection, mapping } = fixture();
  mapping.classes = [];
  assert.throws(
    () => compileSisImportPlan(projection, mapping),
    /Class mapping coverage mismatch/,
  );
});

test("SIS import plan requires explicit treatment of unused legacy sections", () => {
  const { projection, mapping } = fixture();
  mapping.ignored_section_refs = [];
  assert.throws(
    () => compileSisImportPlan(projection, mapping),
    /ignored_section_refs must exactly cover/,
  );
});

test("SIS import plan binds the configured current session to exactly one target current session", () => {
  const { projection, mapping } = fixture();
  mapping.sessions[0].target.is_current = false;
  assert.throws(
    () => compileSisImportPlan(projection, mapping),
    /Exactly one target session must be current/,
  );
});
