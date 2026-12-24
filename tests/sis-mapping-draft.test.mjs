import assert from "node:assert/strict";
import test from "node:test";
import { projectSisRehearsalSql } from "../tools/legacy-migration/project_sis_rehearsal.mjs";
import { buildSisImportMappingDraft } from "../tools/legacy-migration/build_sis_mapping_draft.mjs";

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

test("mapping draft retains only non-PII source labels and source-derived calendar evidence", () => {
  const projection = projectSisRehearsalSql(sql, key);
  const draft = buildSisImportMappingDraft(projection);

  assert.equal(draft.contains_direct_identifiers, false);
  assert.equal(draft.sessions[0].source_label, "2026-27");
  assert.equal(draft.sessions[0].target.starts_on, "2026-04-01");
  assert.equal(draft.sessions[0].target.ends_on, "2027-03-31");
  assert.equal(draft.sessions[0].target.is_current, true);
  assert.equal(draft.classes[0].source_label, "Grade 6");
  assert.equal(draft.classes[0].target.sequence, null);
  assert.equal(draft.class_sections[0].source_section_label, "A");
  assert.equal(draft.class_sections[0].target.code, "");
  assert.equal(draft.ignored_section_refs.length, 1);
  assert.equal(draft.target_context.tenant_id, "");
  assert.ok(draft.review_required.length >= 4);

  const serialized = JSON.stringify(draft);
  for (const directValue of [
    "ADM-001",
    "Alice",
    "alice@example.test",
    "0500000000",
  ]) {
    assert.equal(serialized.includes(directValue), false);
  }
});
