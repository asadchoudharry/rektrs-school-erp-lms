import assert from "node:assert/strict";
import test from "node:test";
import { projectSisRehearsalSql } from "../tools/legacy-migration/project_sis_rehearsal.mjs";
import { reconcileSisExport } from "../tools/data-reconciliation/reconcile_sis.mjs";

const key = "test-pseudonymization-key-0123456789-abcdef";

const sql = `-- phpMyAdmin SQL Dump
-- Server version: 11.8.8-MariaDB-log

INSERT INTO \`sessions\` (\`id\`, \`session\`) VALUES
(21, '2026-27');

INSERT INTO \`classes\` (\`id\`, \`class\`) VALUES
(21, 'Grade 6');

INSERT INTO \`sections\` (\`id\`, \`section\`) VALUES
(21, 'A');

INSERT INTO \`class_sections\` (\`id\`, \`class_id\`, \`section_id\`) VALUES
(21, 21, 21);

INSERT INTO \`students\` (\`id\`, \`admission_no\`, \`firstname\`, \`email\`, \`mobileno\`, \`is_active\`) VALUES
(63, 'ADM-001', 'Alice', 'alice@example.test', '0500000000', 'yes');

INSERT INTO \`student_session\` (\`id\`, \`session_id\`, \`student_id\`, \`class_id\`, \`section_id\`, \`is_leave\`, \`is_alumni\`, \`is_active\`) VALUES
(88, 21, 63, 21, 21, 0, 0, 'no');

INSERT INTO \`sch_settings\` (\`id\`, \`session_id\`, \`start_month\`) VALUES
(1, 21, 4);
`;

test("Smart School SQL projection removes direct identifiers and preserves SIS relationships", () => {
  const projection = projectSisRehearsalSql(sql, key);
  const serialized = JSON.stringify(projection);

  for (const directValue of [
    "ADM-001",
    "Alice",
    "alice@example.test",
    "0500000000",
  ]) {
    assert.equal(serialized.includes(directValue), false);
  }

  assert.equal(projection.expected_counts.sessions, 1);
  assert.equal(projection.projection_metadata.academic_year_start_month, 4);
  assert.equal(projection.sessions[0].label, "2026-27");
  assert.equal(projection.sessions[0].starts_on, "2026-04-01");
  assert.equal(projection.sessions[0].ends_on, "2027-03-31");
  assert.equal(projection.classes[0].label, "Grade 6");
  assert.equal(projection.sections[0].label, "A");
  assert.equal(projection.expected_counts.class_sections, 1);
  assert.equal(projection.expected_counts.students, 1);
  assert.equal(projection.expected_counts.student_sessions, 1);
  assert.equal(projection.student_sessions[0].status, "active");
  assert.match(projection.students[0].student_number, /^[a-f0-9]{64}$/);
  assert.notEqual(projection.sessions[0].id, projection.classes[0].id);
  assert.equal(
    projection.class_sections[0].class_id,
    projection.student_sessions[0].class_id,
  );
  assert.equal(
    projection.class_sections[0].section_id,
    projection.student_sessions[0].section_id,
  );

  const report = reconcileSisExport(projection);
  assert.equal(report.summary.checks_total, 11);
  assert.equal(report.summary.checks_passed, 11);
  assert.equal(report.summary.checks_blocked, 0);
  assert.equal(report.summary.ready_for_import, true);
});

test("Smart School SQL projection fails closed without a strong pseudonymization key", () => {
  assert.throws(
    () => projectSisRehearsalSql(sql, "short-key"),
    /must be at least 32 characters/,
  );
});

test("Smart School SQL projection derives activity from configured session and student state, not student_session.is_active", () => {
  const projection = projectSisRehearsalSql(sql, key);

  assert.equal(projection.student_sessions[0].status, "active");
  assert.match(
    projection.projection_metadata.status_rule,
    /configured current session/,
  );
});
