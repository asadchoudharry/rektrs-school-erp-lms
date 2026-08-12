# Phase 4 acceptance register

Last updated: 8 August 2026.

| Capability | Source | Interactive product | Executable acceptance |
| --- | --- | --- | --- |
| Daily, period and subject attendance | Complete schema/action/read API/OpenAPI | Connected role-scoped register and authoritative submission | Pending PostgreSQL/Pest/RLS |
| QR, barcode and offline event identity | Unique source-event contract complete | Sync health and source visibility | Pending device/provider replay tests |
| Attendance corrections | Request/decision actions, read queue, API, maker-checker and total recalculation complete | Connected approval queue | Pending PostgreSQL/Pest concurrency tests |
| Staff attendance | Tenant/RLS schema, idempotent action and API complete | Separate staff register with device sources | Pending HR membership, device replay and payroll-boundary tests |
| Recurring class timetable | Complete schema/action/read API/OpenAPI | Connected weekly calendar and entry composer | Pending PostgreSQL/Pest |
| Teacher, room and section overlap detection | Complete source action/review schema | Conflict review and resolution rehearsal | Pending concurrency tests |
| Substitutions | Availability/workload rules, role-scoped queue, separate approval, audit and outbox complete | Connected approval desk | Pending concurrent workload and notification-provider tests |
| Exam setup | Versioned exam/assessment setup action and API complete | Setup composer and validation controls | Pending PostgreSQL/Pest and import tests |
| Grade calculation | Fixed-point calculator complete | Marks validation and grade preview | Unit/Pest runtime execution pending |
| Marks entry | Versioned source action/read API/OpenAPI | Connected editable subject register | Pending database journey and bulk-import tests |
| Marks lock and result approval | Maker-checker action/API complete | Four-stage control pipeline | Pending actor/policy and concurrency tests |
| CBSE and online assessment adapters | Extension schema, evidence action/API, attempt hashes and competency observations complete | Adapter evidence workspace | Pending board/provider fixtures, device and proctor validation |
| Result publication | Immediate/scheduled source action/API, role-scoped read state and idempotent student/guardian receipts complete | Connected publication control and acknowledgement desk | Pending delivery-provider, parent-portal and runtime tests |
| Academic report jobs | Purpose, audit, storage-path-free reads, expiry, queued worker, checksum/MIME/size evidence and retry states complete | Connected report library, queue and integrity proof | Bind production PDF/XLSX/CSV renderers; object-storage and expiry tests remaining |
| TypeScript and Flutter/Dart clients | Five read models and commands source-aligned | Connected web boundary and mobile contract readiness visible | Live API, offline replay and device tests pending |
| Legacy reconciliation | Deterministic sanitized reconciliation CLI, fixture, report and mapping rules complete | Evidence boundary visible | Approved sanitized production database required |
| Curriculum frameworks and outcomes | Versioned authority/program framework, measurable outcomes and assessment rules complete | Outcome coverage and framework evidence visible | Pending PostgreSQL/RLS and approved authority fixtures |
| Curriculum maps and units | Session/class/subject maps, exact outcome coverage, separate approval, ordered units and balanced minutes complete | Interactive curriculum map, progress and approval gate | Pending approved legacy data and concurrency tests |
| Lesson plans and resources | Versioned objectives/activities/assessment, separate HOD approval and scan/accessibility evidence complete | Interactive lesson planner and review queue | Pending storage/scanner and authenticated teacher/HOD UAT |
| Teaching and homework evidence | Approved-plan-bound delivery receipts, attendance snapshot and outcome/rubric homework linkage complete | Delivery rail and evidence action | Pending queue/replay and approved production reconciliation |
| Observation and recovery | Independent bounded observation and separate-owner recovery plan complete | Quality review, coverage table and recovery action | Pending policy approval and concurrency tests |
| Annual calendar | Academic-session, audience and timezone-bound event evidence complete | Academic milestone schedule | Pending approved Annual Calendar import |
| Curriculum reconciliation | 58 sanitized rows, 22/22 controls, zero blockers | Interactive assurance workspace | Approved production data required |

Phase 4 is **in progress — the teacher/admin source-connected vertical is implemented and executable runtime acceptance is pending**.

“Source complete” means the normalized migration, models, actions, requests,
resources, routes, OpenAPI operations, client snapshots and source guard tests
exist. It does not mean Smart School attendance, timetable, examination or
report data has been migrated or that production calculations have been
accepted.

## Non-negotiable acceptance gates

1. PostgreSQL migrations and forced RLS policies execute successfully.
2. Cross-tenant HTTP, job, cache, report and artifact attacks fail closed.
3. Duplicate QR/offline events replay idempotently without double attendance.
4. Concurrent timetable writes cannot hide room, teacher or section conflicts.
5. Grade calculations match agreed fixtures at boundaries and use no float.
6. The marks actor cannot approve the same result set.
7. Results cannot publish while marks are missing, unlocked or unapproved.
8. Report exports require a purpose, contain only authorized fields and expire.
9. Approved sanitized Smart School counts and calculations reconcile or enter a
   blocking review queue.
10. Staff attendance remains separate from student attendance and cannot attach
    to an inactive tenant membership.
11. A substitution cannot be approved by its requester and cannot bypass
    availability or configured workload rules.
12. CBSE observations and online attempt/proctor evidence remain extensions over
    the shared fixed-point exam/result identity.
13. Student/guardian acknowledgements are idempotent and cannot be recorded for
    an unpublished result.
14. Every ready artifact records a checksum, MIME type, byte count and verified
    retention deadline.
15. Curriculum, map and lesson-plan approvals require a different authorized actor.
16. Teaching evidence cannot attach to an unapproved or superseded lesson plan.
17. Observation remains advisory and cannot create an automatic employment consequence.
18. Coverage recovery separates approval authority from execution ownership.
19. Annual Calendar events retain exact session, audience, timezone and immutable evidence.
