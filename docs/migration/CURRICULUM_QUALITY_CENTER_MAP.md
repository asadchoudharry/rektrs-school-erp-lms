# Curriculum quality migration map

## Legacy sources

| Legacy area | Target boundary | Required migration evidence |
| --- | --- | --- |
| Smart School `lesson_plan`, lesson/topic and syllabus records | Versioned curriculum maps, units and lesson plans | Stable legacy ID, class/subject/session identity, ordered topic mapping and source checksum |
| Homework and assignment records | Outcome/rubric-bound homework links | Approved lesson version, outcome set, rubric and due-time evidence |
| Download Center teaching files | Quarantined lesson resources | Tenant artifact reference, content checksum, malware scan and accessibility review |
| Class/subject attendance | Teaching evidence snapshot | Approved plan identity, occurrence time and attendance snapshot checksum |
| Teacher lesson-plan review | Separate plan approval and observation | Requester/reviewer hashes, immutable rubric version and evidence checksum |
| Annual Calendar | Academic-session calendar event | Event identity, audience, timezone, start/end and content checksum |

## Transformation rules

1. Preserve every imported source identity through the reversible legacy-ID ledger.
2. Do not infer curriculum outcomes from free-text lesson notes. Unmapped records enter a
   blocking steward queue.
3. Do not infer teaching completion from timetable presence. A delivery receipt requires
   explicit approved-plan and attendance evidence.
4. Do not convert a legacy file into an approved resource until scanning, checksum and
   accessibility evidence pass.
5. Do not infer lesson approval from record existence or editor identity.
6. Do not infer teacher performance or an employment consequence from observation text.
7. Calendar events without a resolvable academic session and timezone remain blocked.
8. Duplicate plans are resolved by session, class, subject, lesson date, version and checksum;
   they are never silently overwritten.
9. Every correction is reversible and retains source snapshot, actor and evidence checksum.
10. `ready_for_production: true` is forbidden until approved production reconciliation,
    forced-RLS, concurrency and authenticated UAT evidence all pass.

## Sample rehearsal

The sanitized fixture contains 58 evidence rows and passes all 22 deterministic controls.
The generated report remains `ready_for_production: false`.
