# Curriculum, Lesson Planning & Academic Quality Control Center

Status: **Source complete — runtime acceptance pending.**

## Accepted source evidence

- Versioned curriculum-quality policy with independent maker-checker publication.
- Authority- and program-bound curriculum frameworks with immutable content checksums.
- Unique measurable outcomes linked to subject, stage and assessment rules.
- Session, class and subject curriculum maps with exact outcome coverage and separate approval.
- Ordered, dated curriculum units with planned teaching minutes and balanced calendar evidence.
- Versioned lesson plans linking objectives, activities and assessment evidence.
- Quarantined, scanned and accessibility-reviewed lesson resources.
- Delivery evidence accepted only for an approved lesson-plan version.
- Homework links preserve the exact outcome set, rubric and due-time evidence.
- Independent rubric-based academic observations use bounded integer basis-point scores.
- Coverage recovery separates approval authority from execution ownership.
- Academic calendar events bind session, audience, timezone and immutable event evidence.
- Fourteen tenant-owned tables use `ENABLE ROW LEVEL SECURITY`, `FORCE ROW LEVEL SECURITY`
  and `app.tenant_id` isolation.
- Sixteen governed Laravel API operations have TypeScript and Flutter/Dart client parity.
- Interactive desktop/mobile Academic Quality workspace covers command, curriculum map,
  lesson planning, teaching evidence, observation, recovery and reconciliation.
- Deterministic **58 evidence-row / 22-control** rehearsal passes with zero blockers while
  remaining explicitly `ready_for_production: false`.

## Non-negotiable controls

1. A curriculum policy, curriculum map or lesson plan cannot be approved by its requester.
2. Framework versions and policy versions advance monotonically without gaps.
3. A curriculum map cannot publish unless every required outcome is represented exactly once.
4. Units require a published map and retain stable ordering, dates and planned minutes.
5. Delivery evidence requires an approved lesson-plan version and an attendance snapshot.
6. Lesson resources remain quarantined until malware and accessibility evidence passes.
7. Homework cannot detach from the approved outcome set and rubric version.
8. Academic observation is advisory, independently authored and cannot trigger an automatic
   employment or disciplinary consequence.
9. Coverage recovery preserves exact gap/action evidence and separates approval from execution.
10. Calendar events cannot cross academic-session or timezone boundaries silently.
11. Direct learner, guardian or staff identifiers are rejected from migration rehearsal data.
12. Reconciliation requires exactly 58 evidence rows, 22 passing controls and zero blockers.

## Runtime gates still required

- Execute Laravel/PostgreSQL/Valkey migrations, transactions and forced-RLS tests.
- Import approved Smart School Lesson Plan, syllabus/topic and Annual Calendar data.
- Bind the approved curriculum-authority framework and institution policy versions.
- Execute concurrent plan/map approvals, lesson versioning, delivery replay and recovery ownership attacks.
- Bind tenant-isolated object storage, malware scanning and accessibility evidence for resources.
- Reconcile approved production outcomes, plans, lessons, homework, teaching evidence and calendar records.
- Complete authenticated teacher, HOD, academic administrator and principal UAT.
- Obtain curriculum/academic authority approval before enabling live decisions.

No runtime-only gate is marked complete in this checkpoint.
