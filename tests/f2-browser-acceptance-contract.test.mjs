import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
const read = path => readFile(new URL('../' + path, import.meta.url), 'utf8');
test('academic workspace requests supported timetable page size', async () => {
  const workspace = await read('app/school-academic-workspace.tsx');
  assert.doesNotMatch(workspace, /getTimetable\(\{ perPage: 200 \}\)/);
  assert.match(workspace, /getTimetable\(\{ perPage: 100 \}\)/);
});
test('browser evidence never claims unreviewed visual or mutation acceptance', async () => {
  const script = await read('scripts/acceptance/f2-browser.mjs');
  assert.match(script, /F2_QA_SYNTHETIC_TENANT/);
  assert.match(script, /visualParity: 'REVIEW_REQUIRED'/);
  assert.match(script, /browserMutationJourney: 'NOT_RUN'/);
  assert.match(script, /class-subject\.html/);
  assert.match(script, /class-time-table\.html/);
  assert.match(script, /exam-types\.html/);
  assert.doesNotMatch(script, /storageState\(|tracing\.start\(/);
});
