import test from 'node:test';
import assert from 'node:assert/strict';
import { verifyAcademic } from './academic.mjs';
import { Blocked } from './evidence.mjs';
const good={subject_offerings:1,scheduled_with_subject:1,timetable_scope_errors:0,
attendance_registers:1,attendance_entries:4,attendance_present:1,attendance_absent:1,
attendance_late:1,attendance_excused:1,attendance_errors:0,approved_corrections:1,
correction_checker_errors:0,exam_assessments:1,assessment_scope_errors:0,
graded_results:1,marks_total_scaled:'9000',result_errors:0,published_exams:1,published_results:1,publication_errors:0};
test('requires independently recorded totals and nonempty journeys',()=>{
 assert.deepEqual(verifyAcademic(good,{...good}),good);
 assert.throws(()=>verifyAcademic(good,null),Blocked);
 assert.throws(()=>verifyAcademic(good,{...good,marks_total_scaled:'8999'}));
 for(const patch of [{attendance_errors:1},{result_errors:1},{approved_corrections:0},
 {scheduled_with_subject:0},{published_results:0},{attendance_entries:5}]){
 const bad={...good,...patch};assert.throws(()=>verifyAcademic(bad,bad));
 }
});
