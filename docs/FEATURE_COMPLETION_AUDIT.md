# Functional completion audit

Audit date: 12 August 2026.

## Executive truth

The repository contains a broad domain schema, write-side Laravel operations,
security controls, API contracts, migration tooling and visually rich review
workspaces. It is not yet a complete operational ERP frontend/backend.

At this checkpoint:

- 397 Laravel API operations are declared, including 72 GET/read operations;
- the hosted SIS workspace can authenticate directly to the Laravel runtime,
  replace rehearsal rows, enroll students, stage/decide profile corrections,
  transfer households, reconcile duplicate identities, read academic structure,
  execute five lifecycle transitions and render role-scoped student/guardian views;
- the academics workspace now has the same source-connected boundary for
  teacher/admin overview, attendance, timetable, examinations and report jobs;
- admissions and finance now add role-scoped application, plan, family,
  ledger, adjustment and operations reads plus a partial connected command desk;
- all nine indexed verticals now have source-connected runtime adapters; several
  command forms and the platform/tenancy administration surface remain partial;
- the first Dokploy runtime reached Laravel migration discovery but failed
  before application migrations because PHP 8.4 rejected ineffective global
  exception imports; the six-file compatibility hotfix is source-verified and
  awaiting redeployment;
- zero modules have passed the full completion definition below; and
- production remains NO-GO.

## Completion definition

A feature is complete only when all six layers exist and pass:

1. PostgreSQL schema, constraints, tenant ownership and forced RLS;
2. authorized command/write API with idempotency, concurrency and audit rules;
3. authorized read/query API with pagination, filtering and minimum disclosure;
4. role-based frontend connected to those APIs, including loading, empty,
   validation, conflict and failure states;
5. executable Laravel/PostgreSQL/Valkey and browser/device acceptance; and
6. approved Smart School or institution data reconciliation.

Source code, a schema, a test fixture or an interactive rehearsal does not by
itself satisfy this definition.

## Module audit

| Module | Database | Write API | Read API | Connected UI | Runtime QA | Approved data |
| --- | --- | --- | --- | --- | --- | --- |
| Platform and tenancy | Implemented source | Implemented source | Partial | Rehearsal | Pending | Required |
| SIS and lifecycle | Implemented source | Implemented source | Student/household/governance/structure/portal reads implemented | Connected source adapter | Pending | Required |
| Academics | Implemented source | Implemented source | Role-scoped overview/attendance/timetable/exam/report reads implemented | Connected source adapter | Pending | Required |
| Admissions and finance | Implemented source | Implemented source | Role-scoped admission/family/ledger/operations reads implemented | Partial connected source adapter | Pending | Required |
| LMS and communications | Implemented source | Implemented source | Role-scoped learning and communication reads implemented | Partial connected source adapter | Pending | Required |
| HR and operations | Implemented source | Implemented source | Seven role-scoped operations reads implemented | Partial connected source adapter | Pending | Required |
| Family, safety and wellbeing | Implemented source | Implemented source | Seven role-scoped minimum-disclosure reads implemented | Partial connected source adapter | Pending | Required |
| Analytics, AI and extensions | Implemented source | Implemented source | Seven staff-only aggregate/governance/extension reads implemented | Partial connected source adapter | Pending | Required |
| Flutter mobile | Implemented source | Implemented source | Seven user-owned and role-scoped reads implemented | Partial connected source adapter | Device runtime required | Required |
| Migration and release | Implemented source | Implemented source | Seven staff-only minimum-disclosure reads implemented | Partial connected source adapter | Pending | Required |

## Current functional slice

The completion-oriented source verticals now include release governance,
Flutter mobile control,
staff-only analytics,
AI-governance and extension controls alongside SIS directory, enrollment,
profile correction, household transfer, duplicate reconciliation, academic
structure, lifecycle execution and role-scoped portal views, plus academic
teacher/admin operations:

- seven staff-only release reads for readiness totals, migration rehearsals,
  runtime/assurance evidence, restore drills, four UAT cohorts, candidates and
  cutover/rollback state;
- release documents exclude source/artifact/backup/command/evidence checksums,
  actor hashes and provider or infrastructure secrets;
- the connected release workspace uses memory-only authentication, independent
  view loading and no rehearsal fallback, while keeping live cutover unavailable;
- source progress is explicitly 9/9 connected verticals while operational
  acceptance remains 0/9 until runtime, data and launch evidence pass;

- seven mobile reads for the signed-in role's overview, own installations,
  monotonic sync state, push consent, handoffs/media/jobs, journey acceptance and
  staff-only release readiness;
- connected web and injectable Flutter adapters that never substitute rehearsal
  records after authentication, plus a platform secure-session vault;
- minimum-disclosure mobile documents that exclude device/public-key hashes,
  session or push secrets, aggregate/payload checksums, storage references,
  signing identity, evidence checksums and actor hashes;

- seven staff-only intelligence reads for command totals, versioned metrics,
  pseudonymous learner-support signals, AI profiles/budgets/evaluations, signed
  packages, scoped installations/policy packs and credential status;
- institutional intelligence is denied to student/guardian portals and excludes
  protected factors, direct identities, free text, raw AI content, provider
  request IDs, evidence/signature/configuration hashes and credential proof
  references;
- the connected management workspace uses memory-only authentication, loads
  documents independently, preserves denied/empty states and connects human
  signal review plus extension/installation decisions; and

- tenant/institution-scoped paginated student list;
- student detail with household, guardians, active enrollment and lifecycle
  evidence;
- versioned student, guardian and household profile records;
- encrypted correction payloads;
- one pending correction per student;
- exact idempotent request replay;
- maker-checker approval;
- stale-version, no-op, student-identity and guardian-contact duplicate guards;
- checksum-only immutable audit evidence; and
- OpenAPI, TypeScript, Flutter and visible SIS register/correction/governance
  workspace alignment;
- fail-closed explicit browser-origin configuration; and
- non-destructive canonical aliases that refuse to hide an active enrollment.
- institution-scoped campus/session/program/class/section capacity reads;
- real promotion, transfer, withdrawal, graduation and re-admission commands;
- server-reloaded lifecycle results guarded by enrollment ID/version; and
- exact-replay portal identities with minimum-disclosure learner access.
- role-scoped academic command overview and capabilities;
- teacher-limited sections, registers, rosters, timetable entries, assessments
  and report jobs;
- connected attendance submission, correction decisions, timetable creation,
  substitution decisions, marks/lock/approval/publication and report queues;
- storage-path-free report reads with checksum and expiry authorization; and
- OpenAPI, strict TypeScript and Flutter parity for all five academic reads.
- eight institution/context-scoped admissions and finance reads;
- portal family-account scope restricted to the caller's linked household;
- minimum-disclosure family documents, payments, allocations and append-only
  ledger evidence without provider secrets or delivery destinations;
- connected application decisions, fee-plan stage/publish, invoice posting,
  payment allocation, adjustment decisions, period close and governed export;
  and
- fail-closed connected role gaps that cannot silently fall back to rehearsal
  counts or mutate illustrative state.
- seven institution/campus-scoped HR and operations read models covering
  control totals, employee/leave/payroll, library custody, transport, hostel,
  inventory/assets and front-office/service queues;
- connected leave, payroll, hostel-leave, procurement and visitor-transition
  decisions using server capabilities; and
- minimum disclosure that withholds bank profiles/artifact paths, raw GPS and
  device identities, visitor/requester hashes, guardian destinations, welfare
  narratives and asset serial references.
- seven role-scoped family, safety and wellbeing reads covering cross-domain
  action totals, family service/consent, campus readiness/command, learner
  support and separately authorized safeguarding case state;
- portal identities restricted to linked learners with active enrollment in
  the selected campus, with portal access always denied to restricted casework;
- connected family-request, appointment, safety-incident and safeguarding
  transitions that refresh server truth; and
- minimum-disclosure documents that omit direct identities, guardian
  destinations, actor hashes, evidence checksums, clinical notes and all
  safeguarding narratives.

The hosted SIS screen remains a review surface until the Laravel runtime is
connected. That connection and real PostgreSQL feature execution are still
open gates, not hidden completion claims.

## Implementation priority

Continue module by module in complete vertical slices, not by adding more
isolated write contracts:

1. execute and reconcile the complete connected SIS vertical on the approved
   PostgreSQL runtime and institution data;
2. execute and reconcile the connected academic teacher/admin vertical;
3. execute and reconcile admissions/finance, while completing its remaining
   connected application-conversion, assignment, receipt and reminder forms;
4. execute and reconcile LMS/communications and complete its remaining forms;
5. execute and reconcile HR/operations and bind approved devices/providers;
6. execute and reconcile family, safety and wellbeing, while completing its
   evidence-heavy consent, accountability, clinic and disclosure forms;
7. connect analytics, AI and extensions to approved aggregate/provider reads;
8. complete Flutter domain journeys; and
9. execute the integrated runtime, migration, provider, data and UAT gates.
