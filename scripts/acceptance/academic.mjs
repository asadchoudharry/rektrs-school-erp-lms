import { readFileSync } from 'node:fs';
import { query } from './sql.mjs';
import { Blocked, requireProof } from './evidence.mjs';

export const academicQuery = readFileSync(new URL('../../apps/platform/tests/Fixtures/acceptance-academic.sql', import.meta.url), 'utf8');
const positive = ['subject_offerings','scheduled_with_subject','attendance_registers','attendance_entries',
  'approved_corrections','exam_assessments','graded_results','published_exams','published_results'];
const zero = ['timetable_scope_errors','attendance_errors','correction_checker_errors','assessment_scope_errors','result_errors','publication_errors'];
const counts = [...positive,...zero,'attendance_present','attendance_absent','attendance_late','attendance_excused'];
export function verifyAcademic(actual, expected) {
  if (!expected) throw new Blocked('Signed independent academic totals missing');
  const keys = [...counts,'marks_total_scaled'].sort();
  requireProof(JSON.stringify(Object.keys(actual).sort())===JSON.stringify(keys) &&
    JSON.stringify(Object.keys(expected).sort())===JSON.stringify(keys),'Academic metric coverage mismatch');
  for (const k of counts) requireProof(Number.isSafeInteger(actual[k]) && actual[k]>=0 &&
    expected[k]===actual[k],'Academic count mismatch: '+k);
  requireProof(typeof actual.marks_total_scaled==='string' && /^\d+$/.test(actual.marks_total_scaled) &&
    actual.marks_total_scaled===expected.marks_total_scaled,'Scaled marks mismatch');
  for(const k of positive) requireProof(actual[k]>0,'Missing executed academic fixture: '+k);
  for(const k of zero) requireProof(actual[k]===0,'Academic invariant failed: '+k);
  requireProof(actual.attendance_entries===actual.attendance_present+actual.attendance_absent+
    actual.attendance_late+actual.attendance_excused,'Attendance conservation failed');
  requireProof(actual.published_results<=actual.graded_results,'Published result count invalid');
  return actual;
}
export function reconcileAcademic(tenant, expected, target=null) {
  if(!expected) throw new Blocked('Signed independent academic totals missing');
  return verifyAcademic(query(tenant,academicQuery,target),expected);
}
