import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const read = path => readFile(new URL('../' + path, import.meta.url), 'utf8');

test('F2 browser runner explicitly selects authorized school context', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  assert.match(script, /F2_QA_TENANT_NAME/);
  assert.match(script, /F2_QA_INSTITUTION_NAME/);
  assert.match(script, /F2_QA_CAMPUS_NAME/);
  assert.match(script, /F2_QA_SESSION_NAME/);
  assert.match(script, /Multiple .* choices exist/);
});

test('F2 admin browser journey creates and verifies native academic records', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  for (const action of ['createSubject(', 'createOffering(', 'Save changes', 'Confirm deletion', 'createTimetable(', 'createExam(']) {
    assert.ok(script.includes(action), 'Missing acceptance action: ' + action);
  }
  assert.match(script, /subject_create_offering_create_update_delete_timetable_create_exam_create/);
  assert.match(script, /F2_QA_TIMETABLE_WEEKDAY/);
  assert.match(script, /F2_QA_TIMETABLE_STARTS_AT/);
  assert.match(script, /F2_QA_TIMETABLE_ENDS_AT/);
  assert.match(script, /read_only_controls_absent/);
});

test('F2 browser captures both roles and all PreSkool references at both viewports', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  assert.match(script, /width: 1440, height: 900/);
  assert.match(script, /width: 390, height: 844/);
  for (const page of ['class-subject.html', 'class-time-table.html', 'exam-types.html']) assert.ok(script.includes(page));
  assert.match(script, /CAPTURED_REVIEW_REQUIRED/);
  assert.match(script, /PENDING_HUMAN_COMPARISON/);
});

test('F2 browser evidence refuses non-synthetic tenants and checks page overflow', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  assert.match(script, /F2_QA_SYNTHETIC_TENANT/);
  assert.match(script, /Use an isolated synthetic QA tenant only/);
  assert.match(script, /documentWidth <= dimensions\.viewportWidth/);
  assert.doesNotMatch(script, /storageState\(|tracing\.start\(/);
});

test('offering browser runner waits for the created subject name in the offering register', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  assert.match(script, /async function createOffering\(subjects, code, name, credits\)/);
  assert.match(script, /getByRole\('row'\)\.filter\(\{ hasText: name \}\)\.last\(\)/);
  assert.match(script, /getByText\('Saved successfully\.', \{ exact: true \}\)/);
  assert.doesNotMatch(script, /const safeName/);
});
