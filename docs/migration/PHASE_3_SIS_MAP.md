# Phase 3 Smart School to Laravel SIS map

Status: lifecycle, privacy-safe SQL projection, reconciliation, deterministic
structural import planning and governed non-PII academic-structure target
execution and restricted PII bundle sealing and separately approved privileged student/household/guardian/enrollment database executor source implemented; canonical runtime, approved-data execution and complete target reconciliation remain acceptance gates.

| Smart School 7.2 evidence | New bounded model | Migration rule |
| --- | --- | --- |
| `sessions` | `academic_sessions` | Preserve legacy ID in `legacy_record_links`; derive dates from the tenant-approved session calendar because legacy `session` stores only a label. |
| `classes` | `academic_classes` | Map class label to a stable institution program and explicit progression sequence. |
| `sections` + `class_sections` | `academic_sections` | Materialize campus-scoped class/section records; reject orphan class or section references. |
| `subjects` | `subjects` | Preserve code, name and theory/practical type; codes become institution-scoped. |
| `subject_groups`, `subject_group_subjects`, `subject_group_class_sections` | `subject_offerings` | Resolve group membership into session/section subject offerings; keep source rows in the migration ledger. |
| `students` | `students` | Preserve admission number as `student_number`; split identity from family and enrollment data; hash searchable contact identifiers and encrypt contact values. |
| Guardian columns embedded in `students` | `households`, `guardians`, `student_guardians` | Deduplicate by normalized guardian contacts inside a tenant; preserve relationship, financial responsibility and pickup authority explicitly. |
| `student_session` | `enrollments` | One enrollment per student/session; map class and section through the resolved academic structure; transport and hostel assignments move to their Phase 7 contexts. |
| `online_admissions` with `is_enroll` | Phase 5 admission application + Phase 3 enrollment command | Phase 5 owns applicant CRM/payment; accepted records enter SIS only through the idempotent enrollment command. |
| Disable, transfer, withdrawal, graduation, re-admission and promotion controller actions | `student_lifecycle_events` + versioned `enrollments` | Never overwrite history. Close the previous enrollment when required, create a new version for transfer/re-admission and emit immutable lifecycle/audit evidence. |
| Legacy primary keys | `legacy_record_links` | Preserve source system, table and ID with a unique tenant-scoped mapping for replay, rollback and reconciliation. |

## Implemented source contracts

- Tenant-scoped academic sessions, programs, classes, sections, subjects and
  subject offerings.
- Normalized households, guardians, students and guardian links.
- Versioned session enrollment with unique student/session and roll-number
  constraints.
- Durable exact-replay enrollment and lifecycle command receipts. Promotion,
  transfer, withdrawal, graduation and re-admission share absent-key and
  per-student serialization, current-enrollment version preconditions, scoped
  target/roll locks and fail-closed legacy-key handling.
- Graduation is terminal and re-admission accepts withdrawn learners only.
- Tenant membership permission checks with MFA enforcement.
- PostgreSQL RLS on every tenant-owned Phase 3 table.
- Immutable student lifecycle and platform audit events.
- OpenAPI requests and JSON:API-style resources.
- Deterministic sanitized reconciliation, source fingerprints, explicit checks
  and blocking duplicate/orphan review queues.
- A privacy-safe Smart School SQL projector that HMAC-pseudonymizes legacy
  identities and derives current enrollment from the configured session plus
  student/leave/alumni state without committing direct identifiers.
- A checksum-bound structural import-plan compiler that requires explicit
  tenant/institution/campus, session dates, program, class progression,
  class-section mappings and deliberate handling of unused source sections
  before any privileged write executor may run.
- A dry-run-first academic-structure executor that binds the exact approved
  plan to a zero-blocker governed Import Center batch, adopts existing rows only
  on exact approved-field equality, writes tenant-scoped legacy links and commits
  Import Center chunk 1 atomically with program/session/class/section effects.
- A restricted PII bundle sealer that accepts direct identifiers only outside Git,
  verifies exact plan/source binding and student/enrollment coverage, normalizes
  contact evidence, derives deterministic lookup/learner hashes, rejects ambiguous
  guardian/household relationships and emits mode-0600 operator-controlled input
  for the separately approved privileged PostgreSQL executor.
- A separately approved PostgreSQL PII executor and private operator command, with immutable approver/requester identity, encrypted contacts, atomic bounded chunks, tenant-hashed checkpoints and exact live-target replay. Checkpoint 70 canonical runtime passed (114 tests, 841 assertions), and retained Dokploy marker/health smoke passed. Actual institution-data reconciliation and restore remain pending.
- Typed TypeScript and Flutter/Dart contract snapshots.

## Required acceptance evidence

1. Execute the migrations against PostgreSQL.
2. Run Pest tests, including exact replay drift, stale enrollment versions,
   concurrent different-key lifecycle commands, duplicate roll numbers,
   adversarial cross-tenant headers and RLS queries.
3. Add invitation/MFA integration tests for non-platform tenant users.
4. Run the privacy-safe SQL projection and deterministic structural-plan
   compiler against the approved source fingerprint and approved target mapping.
5. Preflight and execute governed academic-structure chunk 1 against
   PostgreSQL, seal the approved direct-identifier package against that exact plan,
   then execute the separately approved privileged PII-bearing student / household /
   guardian / enrollment database importer under the governed batch.
6. Reconcile sessions, classes, sections, students, guardians and enrollments.
7. Resolve duplicates and orphans through review queues, never silent merges.
8. Execute the generated TypeScript and Dart clients against the accepted API
   and complete Flutter device/offline integration.


- Checkpoint 71 adds `sis:reconcile-pii`: actual committed target/relationship/ownership/chunk verification before governed completion, with safe completed-batch replay. Source is implemented; canonical runtime and live staging evidence remain pending for this checkpoint. Institution-data and restore/UAT acceptance remain external.
