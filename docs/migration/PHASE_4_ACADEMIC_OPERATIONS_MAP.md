# Smart School 7.2 → Phase 4 academic operations map

This map is based on authorized install-schema and controller evidence. It is a
reversible migration design, not a claim that production rows are reconciled.

| Smart School evidence | Laravel target | Adaptation rule |
| --- | --- | --- |
| `student_subject_attendances` and student/session relationships | `attendance_registers` + `attendance_entries` | Group rows into an explicit daily/period/subject register; resolve the student-session row to one versioned enrollment |
| `staff_attendance` and `staff_attendance_type` | `staff_attendance_registers` + `staff_attendance_entries` + corrections | Keep separate from learner attendance; resolve every row to an active tenant membership and preserve device identity |
| QR attendance add-on routes/events | `attendance_entries.source` + `source_event_id` | Preserve provider event ID; duplicate tenant/event IDs block replay |
| `subject_timetable` | `timetable_entries` | Resolve class/section/subject/teacher; retain legacy ID through `legacy_record_links` |
| Existing timetable changes | `timetable_conflicts` + `timetable_substitutions` + `academic_operation_outbox` | Never silently overwrite; replacement availability/workload, separate approval and notifications have evidence |
| `exam_groups`, `exams`, `exam_schedules` | `exams` + `exam_assessments` | Separate exam lifecycle from subject assessment schedule |
| `exam_group_exam_results` and exam subject/student tables | `assessment_results` | Resolve to enrollment and assessment; preserve absence state and version every write |
| `grades` and `mark_divisions` | `grade_scales.bands` | Convert ranges to integer basis points; block overlaps and gaps |
| CBSE assessment/observation/term evidence | `assessment_extensions` + `cbse_observations` | Keep competency metadata and evidence as a board extension over the shared exam/result core |
| `onlineexam*` tables | `assessment_extensions` + `online_assessment_attempts` | Reuse assessment/result identities; version attempt, submission hash, timing and proctor evidence separately |
| Marksheet, rank, admit card and report routes/views | `academic_report_jobs` | Convert synchronous print views into authorized asynchronous artifacts with expiry |
| Portal/mobile result receipt behavior | `result_acknowledgements` | Record idempotent student/guardian receipts without treating message delivery as academic approval |

## Reconciliation rules

- Every legacy row keeps source table, source primary key and migration batch.
- Student references must resolve to exactly one enrollment for the target
  academic session.
- Attendance counts reconcile by date, section, status and subject when present.
- Timetable entries reconcile by weekday, time, section, subject, teacher and
  room; ambiguous teacher/room values enter review.
- Marks are parsed as decimal strings and stored as two-decimal scaled integers.
- Percentages use basis points; no floating-point source is accepted silently.
- Grade boundaries, absent candidates, optional subjects, CBSE observations and
  rank tie-breaks require approved rule fixtures before import.
- Report artifacts are regenerated from reconciled target data; legacy rendered
  files are evidence only.
- Staff attendance and learner attendance reconcile independently; cross-entity
  joins are a blocking review item.
- Duplicate QR, biometric or offline event IDs across learner/staff inputs block
  replay rather than double-counting.
- Online marks must arrive as decimal strings or scaled integers; floating-point
  source values enter a blocking review queue.
