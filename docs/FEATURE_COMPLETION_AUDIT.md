# Functional completion audit

## Cycle 451 canonical local profile passed

The canonical Docker-free empty-tenant profile and evidence verifier both exit 0, with real native services, Laravel tests, restore, forced RLS, cleanup and tamper rejection. Unrelated 10+10 diagnostics are executable hash-bound scope exclusions; full-platform acceptance is not implied. See `EMPTY_TENANT_NATIVE_451_REPORT.md`.

## Cycle 420 scoped closeout

Recorded empty-tenant auth and onboarding lint gaps are fixed and tested. Native recovery runs with a regional PostgreSQL server and UTC application connections; 16 Laravel tests, 43 focused Node tests and exact 396-table RLS verification pass. Same unrelated full-source failures remain; Docker is explicitly environment-blocked. See `EMPTY_TENANT_RECOVERY_420_REPORT.md`. No operational module or production acceptance is inferred.

## Cycle 367 local empty-school recovery evidence

The isolated synthetic database recovery slice passed; it does not mark any module production accepted. See `EMPTY_TENANT_RECOVERY_367_REPORT.md` for exact executed tests, source hashes and existing full-gate blockages.


Audit date: 4 October 2026.

## Executive truth

The repository contains broad domain schema, write-side Laravel operations,
security controls, API contracts, migration tooling and source-connected role
workspaces. It is not yet a production-accepted operational ERP/LMS.

At this checkpoint:

- 404 Laravel API operations are declared, including 76 GET/read operations;
- SIS and academics use connected source adapters for their principal role
  journeys under the shared authenticated School context;
- admissions and finance now run their canonical routes through the shared
  School session with application, family-ledger and finance command workflows;
- LMS and communications now run canonical `/lms` and `/communications` through
  the same shared School session, with live course, assessment, gradebook,
  live-class, communication and governed trust workflows rather than a second
  module login or manual context identifiers;
- all nine indexed verticals have source-connected runtime adapters, although
  several later verticals still have partial command surfaces;
- the repository-level Laravel/PostgreSQL/Valkey runtime gate has executed
  successfully across the checkpoint-63 workflow, SIS, academics, admissions,
  finance-receipt, operations, LMS submission/certificate and wellbeing
  hardening tranche; this is still not a substitute for Dokploy staging,
  provider, approved-data, browser/device or role-UAT acceptance;
- checkpoint 71 fresh SaaS setup passed the canonical runtime gate (121 tests,
  883 assertions) and initially passed live Dokploy smoke; the later recheck
  37154100698 timed out and captured HTTP 504 for `/up` and frontend. Subsequent
  live smoke 37155671408 passed marker, `/up` and frontend checks; reachability
  recovered, while the upstream root cause remains unverified;
- checkpoint 67 makes the richer operations, student-care and intelligence
  workspaces canonical on their school routes while mobile and release
  governance reuse the same authenticated School session;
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
6. fresh tenant setup and newly created school-data acceptance; no legacy student/related-data import.

Source code, a schema, a test fixture or an interactive rehearsal does not by
itself satisfy this definition.

## Module audit

| Module | Database | Write API | Read API | Connected UI | Runtime QA | Approved data |
| --- | --- | --- | --- | --- | --- | --- |
| Platform and tenancy | Implemented source | Implemented source | Global portfolio and persisted fresh-setup reads; wider platform reads partial | Connected platform fresh setup; wider commands partial | Repository HTTP gate passed; owner/browser acceptance required | Fresh new-data acceptance required |
| SIS and lifecycle | Implemented source | Implemented source | Student/household/governance/structure/portal reads implemented | Connected source adapter | Repository gate passed; approved-data/role acceptance pending | Required |
| Academics | Implemented source | Implemented source | Role-scoped overview/attendance/timetable/exam/report reads implemented | Connected source adapter | Repository gate passed; approved-data/role acceptance pending | Required |
| Admissions and finance | Implemented source | Implemented source | Role-scoped admission/family/ledger/operations reads implemented | Shared-session operational source workspace | Runtime gate passed; role/data acceptance pending | Required |
| LMS and communications | Implemented source | Implemented source | Role-scoped learning and communication reads implemented | Shared-session operational source workspace | Runtime gate passed; provider/role/data acceptance pending | Required |
| HR and operations | Implemented source | Implemented source | Seven role-scoped operations reads implemented | Canonical shared-session connected workspace | Repository gate passed; device/data/role acceptance pending | Required |
| Family, safety and wellbeing | Implemented source | Implemented source | Seven role-scoped minimum-disclosure reads implemented | Canonical shared-session connected workspace | Repository gate passed for wellbeing hardening; broader role/data acceptance pending | Required |
| Analytics, AI and extensions | Implemented source | Implemented source | Seven staff-only aggregate/governance/extension reads implemented | Canonical shared-session connected workspace | Provider/data/role acceptance pending | Required |
| Flutter mobile | Implemented source | Implemented source | Seven user-owned and role-scoped reads implemented | Partial connected source adapter | Device runtime required | Required |
| Migration and release | Implemented source | Implemented source | Seven staff-only minimum-disclosure reads implemented | Shared-session connected source workspace | Repository runtime established; checkpoint-70 live staging smoke passed; external acceptance pending | Required |

## Current functional slice

The completion-oriented source verticals now include release governance,
Flutter mobile control, staff-only analytics, AI-governance and extension
controls alongside SIS directory, enrollment, profile correction, household
transfer, duplicate reconciliation, academic structure, lifecycle execution,
role-scoped portals, academic teacher/admin operations, shared-session
admissions/finance and shared-session LMS/communications.

Release/mobile/intelligence boundaries:

- seven staff-only release reads for readiness totals, migration rehearsals,
  runtime/assurance evidence, restore drills, four UAT cohorts, candidates and
  cutover/rollback state;
- release documents exclude source/artifact/backup/command/evidence checksums,
  actor hashes and provider or infrastructure secrets;
- seven mobile reads for the signed-in role's overview, own installations,
  monotonic sync state, push consent, handoffs/media/jobs, journey acceptance and
  staff-only release readiness;
- connected web and injectable Flutter adapters never substitute rehearsal rows
  after authentication; and
- seven staff-only intelligence reads expose aggregate/governance state while
  withholding protected factors, direct identities, raw AI content, provider
  request IDs and credential proof references.

SIS and academic boundaries:

- tenant/institution-scoped paginated student list and student detail with
  household, guardians, active enrollment and lifecycle evidence;
- versioned student/guardian/household profiles, encrypted corrections,
  one-pending-correction guards, exact replay and maker-checker approval;
- institution-scoped campus/session/program/class/section structure;
- promotion, transfer, withdrawal, graduation and re-admission commands;
- role-scoped academic overview, teacher-limited rosters/registers/timetable,
  assessments and report jobs; and
- connected attendance submission, correction decisions, timetable/substitution
  actions, marks/lock/approval/publication and report queues.

Governed SIS migration execution additionally has a non-PII academic-structure
target-write stage. It is dry-run first, requires an approved zero-blocker
Import Center batch, binds execution to the persisted independent approval
checksum for the exact compiled plan, validates tenant/institution/campus
hierarchy, serializes current-session creation per campus, records stable
replay-safe target checkpoints and fails preflight on dependent legacy-link
conflicts. A restricted PII bundle sealer now binds student/household/guardian/enrollment direct-identifier input to the exact approved structural plan and source fingerprint before any database write. A separately approved privileged PostgreSQL PII executor and dry-run command passed canonical Laravel/PostgreSQL/Valkey runtime (114 tests, 841 assertions), with encryption, atomic bounded chunks, ownership links and exact target replay. Checkpoint 70 live Dokploy smoke passed. That migration tooling is now historical reference. Fresh tenant/new-record acceptance, restore and authenticated role UAT remain gates.

Admissions and finance boundaries:

- fee-plan publication exact replay is bound to the independently authorized
  publisher plus the canonical staged-plan/request fingerprint; payload or
  publisher drift fails closed without duplicating publication evidence;

- eight institution/context-scoped admissions and finance reads;
- portal family-account scope restricted to the caller's linked household;
- minimum-disclosure family documents, payments, allocations and append-only
  ledger evidence without provider secrets or delivery destinations;
- canonical `/admissions` and `/finance` reuse the shared School session;
- connected application intake/decisions/conversion, fee-plan stage/publish and
  assignment, family-account/ledger, invoice posting, payment collection,
  receipt jobs, adjustments, reminders, period close and governed exports; and
- server-owned number-sequence references are resolved through a minimal
  authenticated workspace context without exposing counters, format patterns or
  allocation internals.

LMS and communications boundaries:

- course publication exact replay is bound to the original publisher and the
  locked ordered section/learning-item graph; parent or in-place child-content
  drift fails closed without duplicating publication evidence;

- canonical `/lms` and `/communications` reuse the same in-memory School token
  and selected institution/campus/academic-session context; there is no second
  learning login or manual tenant/context UUID form;
- course creation, separate course publication and student enrollment use the
  existing typed APIs, human-readable selectors and generated replay identities;
- assessment grading uses optimistic grading versions and integer basis-point
  transport; gradebook publication remains server-authoritative;
- enabled non-secret live-provider references can schedule governed live classes
  while provider credentials and meeting identifiers remain server-side;
- communication campaigns retain consent basis, timezone, quiet hours, approved
  template key, in-memory content checksum and maker-checker decisions while raw
  destinations and provider-message IDs never enter the browser document;
- the minimum-disclosure LMS workspace context exposes only active academic
  session metadata, enabled provider references, published certificate
  templates, enabled/verified LTI tool references, review-ready packages,
  moderator-visible posts and capability booleans;
- interoperability review, discussion moderation and certificate issuance are
  connected to human governance, with certificates requiring published
  gradebook evidence; and
- learner artifact upload, quiz-engine scoring, SCORM package upload, xAPI/LTI
  protocol ingestion, realtime transport and channel-provider execution remain
  behind provider/object-storage adapters until official fixtures are bound.

HR/operations and care boundaries now use the canonical shared-session workspaces:

- seven institution/campus-scoped HR and operations read models cover employee/
  leave/payroll, library custody, transport, hostel, inventory/assets and front
  office/service queues with connected leave, payroll, hostel-leave,
  procurement and visitor transitions;
- minimum disclosure withholds bank profiles/artifact paths, raw GPS/device
  identities, visitor/requester hashes, guardian destinations, welfare
  narratives and asset serial references;
- seven role-scoped family, safety and wellbeing reads cover family service/
  consent, campus readiness, learner support and separately authorized
  safeguarding state; and
- portal users are restricted to linked learners while restricted casework
  remains staff-only and narratives/direct identities are withheld.

Checkpoint-63 runtime integrity additionally proves executable exact-replay and
concurrency controls for admissions decisions, finance receipt rendering,
inventory/library/transport custody, payroll approval, LMS assignment
submission/certificate issuance and wellbeing policy/clinic operations. Legacy
operations receipts are accepted only when the old key hash, actor and persisted
business evidence all match; unverifiable or drifted retries fail closed.

Checkpoint-66 release evidence separates live deployment identity from generic
health. The built frontend exposes only a non-secret project/checkpoint marker;
the staging smoke workflow matched that marker and then passed Laravel `/up`
and frontend reachability on merged `staging`. Checkpoint 67 independently
repeated that evidence after its merge; the smoke run still does not replace
approved-data, provider/device, role-UAT, backup/restore or production-cutover acceptance.

Checkpoint-68 hardens the first governed Smart School target-write stage:
the non-PII academic structure is bound to the persisted independent approval
checksum for the exact compiled plan, target identity is replay-stable, target
tenant/institution/campus hierarchy is validated, and current-session creation
shares the same campus-scoped serialization boundary as normal academic writes.
Checkpoint 70 carries that structural executor plus the separately approved PII
executor through the canonical runtime and retained Dokploy marker/health smoke.
Legacy institution-data import is excluded from the fresh app; fresh tenant/new-record acceptance remains a separate gate.

Repository runtime success proves the code can execute against the canonical
Laravel/PostgreSQL/Valkey acceptance harness. It does not establish approved
institution-data correctness, provider conformance, authenticated browser/device
journeys or production readiness.

## Implementation priority

Continue module by module in complete vertical slices, not by adding more
isolated write contracts:

1. accept authenticated fresh school-owner accounts and the connected platform setup, then native new
   SIS records and role journeys;
2. execute and reconcile the connected academic teacher/admin vertical;
3. execute and reconcile admissions/finance against new family/fee fixtures
   and complete institution role acceptance;
4. reconcile LMS/communications against newly created data and bind official live,
   channel, interoperability and tenant-object-storage providers with browser
   role acceptance;
5. execute the canonical shared-session HR/operations workspace against newly created
   data, complete its evidence-heavy workflows and bind approved devices/providers;
6. execute and reconcile the canonical family, safety and wellbeing workspace,
   completing its evidence-heavy consent, accountability, clinic and disclosure forms;
7. execute analytics, AI and extensions against approved aggregate/provider reads;
8. complete Flutter domain journeys; and
9. execute the integrated provider, data, security, performance, backup/restore,
   UAT and cutover gates.

Checkpoint 71 changes the active product to fresh SaaS setup. New schools receive verified empty learner/family/enrollment records and activate without legacy import plans. Legacy imports are blocked for fresh tenants. Canonical runtime passed (121 tests, 883 assertions), PR #52 merged, and checkpoint 71 live Dokploy smoke passed. Historical migration acceptance sections are reference only and are not prerequisites for this fresh app.

Checkpoint 72 adds the authenticated platform fresh-school setup
connection: persisted readiness/action reads, three authorized scoped commands,
independent activation approval and safe TypeScript/Dart transport. The source
preview links to the real console. Canonical PR HTTP/build passed (126 runtime tests, 972 assertions; 553 source
tests); merged runtime/live smoke passed. Owner accounts, browser role UAT and native new-data acceptance remain pending.
No additional module is operationally accepted. The replacement Smart School
7.2 archive is schema/feature reference only; no legacy data import took place.

PR #53 merged as `f7f899f31e20bd84524e149b0159a1052b2dd46d` after final-head
Source Quality 37184680040 and Platform Runtime 37184680042. The runtime evidence
verifier bound the pass to PR merge checkout
`353bd7667e907751e81a60f80be30e9212ba0a0b`. Merged canonical Platform Runtime 37184944125 passed 126 tests and 972 assertions,
with the evidence verifier bound to `f7f899f31e20bd84524e149b0159a1052b2dd46d`
and retained artifact 11296118566. Source Quality 37185157645 passed frontend
build, lint, Dokploy compose and all 553 source tests on
`7be44e4ed4a8ca731c607b62dd5f665111ec123c`. Live smoke 37185157637 matched
checkpoint 72 on attempt 1 and passed Laravel `/up` and frontend checks; artifact
11297116118 retains that evidence. Owner accounts, authenticated browser/role,
native new-data, providers/devices, restore and production acceptance remain
pending. No legacy data was imported and no existing database was reset.


#### Checkpoint 73 candidate — production owner onboarding (not accepted)

A feature branch adds native Laravel/Inertia owner-claim and MFA enrollment user flow. On pre-UI head `e5e82f9`, Source Quality and Platform Runtime passed (37976487754, 37976487671). Subsequent native UI and transport test commits require independent exact-head gates. Operational modules accepted remain **0**. Missing: actual provider invitation delivery, staging/browser role UAT, real academic setup, fresh student/guardian enrollment and production readiness. No old Smart School rows imported.

#### Checkpoint 73 — Actual tenant MFA broker candidate (not accepted)

Added encrypted TOTP challenge broker, lossless schema widening, transactional enrollment/verification, one-time recovery-code non-replay behavior, resumable production owner MFA screen and synthetic acceptance tests. Existing `4299afb7` CI had a green canonical runtime but one failing source assertion due to commentary mentioning a browser-storage API. Fix was committed, but exact-head gates are not yet verified. **0 operational modules accepted, production NO-GO**. Actual invitation channel, academic setup records, browser role UAT and post-activation newly created student/family records remain outstanding.

#### Checkpoint 74 native academic setup and internal preflight (candidate; not operationally accepted)

Real academic-year/program/class/section database writes and tenant-scoped platform API/UI have been added on a feature branch. Academic evidence and launch preflight are derived from current PostgreSQL rows rather than operator-provided arbitrary hashes. This corrects a source-level onboarding readiness gap but does not satisfy provider, live staging, browser/role, academic operating data or production gates. **Verified checkpoint 72; operationally accepted modules 0; production NO-GO.**

#### Checkpoint 75 candidate — single-admin SaaS activation policy (not accepted)

Fresh-school activation is changed from two different platform actors to one explicit MFA-verified platform super-admin review. Normal readiness, restricted RLS, current academic data, learner-empty startup, subscription and audit gates remain; historical governed maker-checker remains. Web approval no longer asks the operator to invent an SHA-256 checksum; the server binds one to the request. **Not a public paid self-service signup**: registration, payments and settlement verification still require connected implementation and QA. Production NO-GO; verified operational modules 0.


### Fresh first-student flow candidate — 2026-10-13

A new tenant receives active STUDENT/HOUSEHOLD numbering sequences as system configuration while preserving empty learner/family counts. The SIS form now loads authorized selectors and session/section choices from Laravel; read-only roles do not receive numbering IDs. Synthetic acceptance covers first new learner/guardian/household/enrollment, idempotent replay, roster and permission denial. These are source changes only until CI and external live staging, real-role browser, provider, newly created data and recovery gates pass. No operational module acceptance is claimed; production remains NO-GO.


### Fresh provisioning idempotency hardening — feature candidate

ProvisionTenant now enforces serialized exact replay against original actor and payload using the tenant provisioning audit as durable checksum authority. Old unreconciled receipts fail closed. No database migration, production database reset or learner import is introduced. Tests and CI must pass for the candidate's exact head before merge. This does not upgrade any module to operationally complete or change the production NO-GO posture.

### Fresh owner MFA workflow candidate

Fresh owner authenticator candidate: Source includes connected TOTP setup and one-time recovery-code display using the established identity API. PostgreSQL integration exercises initial restricted login and newly authorized account access. User/device/browser verification and staging availability are separate outstanding gates; no operational module is accepted.

### Production school-facing application intake — 2026-10-13

Source candidate provides a public school application route, private
application status lookup, responsive production landing page and a protected
platform intake review API. Synthetic PostgreSQL acceptance validates no
student/family/tenant creation, exact replay, consent, encrypted contact, and
unauthorized review denial. This is **not** school self-provisioning or
self-activation: conversion and approved launch remain platform-governed.
Production web MVP, real browser journey and live Dokploy acceptance stay
open. Operational modules accepted remains zero.

### School registration to governed provisioning — code candidate

Global application intake now has a connected production operator review
screen and a transactionally linked conversion to a fresh onboarding tenant.
Native ProvisionTenant retains numbering, subscription, system setup, empty
learner/family counts and RLS. A single application cannot attach to multiple
tenants; retries are actor/request bound. No automatic activation or unverified
owner login is granted. Backend feature tests and source assertions cover
authorization, exact replay and zero legacy import; passing CI and live
deployment are separately required. Operational modules accepted remains 0/9.

### Activated-school first student UI — candidate

Production frontend connects academic and SIS APIs for active owner/registrar, while preserving existing tenant scope, RLS, server numbering and enrollment idempotency. Zero mocked school data; empty roster and error paths included. Operational SIS remains unaccepted until genuine fresh-tenant browser, per-login MFA, mobile/accessibility, live Dokploy routing and restore gates pass.

### Owner self-service academic setup — source candidate, 2026-10-13

Prelaunch academic configuration now has claimed-owner restricted credential exchange, tenant-scoped token and real production Laravel form. It reuses validated native academic setup and evidence checks; ordinary SIS/finance and activation permissions are not granted. Tests cover login, read-before/read-after, exact replay, unauthorized identity and zero imported records. This is not production accepted: vendor delivery, real owner UAT, runtime CI, independent readiness, per-login MFA, recovery and live Dokploy smoke remain open.

## 13 October 2026 — Connected dashboard repair and design candidate (unverified)

The reported production-facing browser experience on `staging.rektrs.com/dashboard` had `Illegal invocation` before live metrics loaded. Code review traced a browser `fetch` receiver hazard in the eight typed API clients used by the connected ERP. The isolated feature candidate wraps default transport calls through `globalThis.fetch` with its correct receiver and adds a Node-executed browser-style regression; the existing typed request headers, role checks, RLS boundaries and injectable transports are preserved. The main Next/Vinext shell also gains enterprise navigation and responsive styling; dashboard indicators show `—` when an authorized read is unavailable rather than fake zero records, and shortcuts are permission-filtered.

**Status:** source candidate only. Browser runtime, full CI/source/build and canonical PostgreSQL/Valkey evidence are pending at the time of this checkpoint; do not infer Dokploy deploy or production acceptance. Operationally accepted modules remain **0**, production remains **NO-GO**, verified release checkpoint remains **72**. The older separate Laravel `/school/get-started` first-student workflow is not silently replaced or given shared browser session access by this CSS/client fix. Fresh tenants remain empty until native creation; legacy student/family import is disabled.

### 13 October 2026 — Phase 75 authenticated owner factor (staging candidate)

Under the previous login path, verified school memberships could request new `tenant:access` tokens without a per-login factor. The candidate requires encrypted TOTP with a one-time persisted counter for school owner/admin or explicitly MFA-required active memberships. Enrolled but revoked/tampered/missing credentials fail closed. A pending-MFA identity may mint only a limited enrollment token.

**Security corrections:** School-context projection now includes user_id, verified enrollment lookup bypasses the uninitialized TenantContext global model scope but remains protected by explicit tenant/user selectors and forced PostgreSQL RLS, and password-only school discovery no longer resets failed-MFA attempts/locks. The 6-digit field is optional for roles without MFA. Typed school token request keeps the per-login mfa_code. Tests cover enrollment, absent/wrong credentials, replay, discovery and lockout counter retention.

**Truth:** source work only until PHP/PostgreSQL/Valkey test run, migration proof, Dokploy deployed commit and real owner/browser acceptance. GitHub Actions are not used as a merge gate per owner instruction. Zero operational modules accepted; production NO-GO. Old learner/family imports remain disabled.


## Cafeteria (M3) — connected source slice

The cafeteria catalog and order/service lifecycle is connected to the authenticated School session. Orders use active campus-session enrolment, tenant-currency items, the active family account and a server-selected institution invoice sequence. Permission gates, the order-options endpoint, OpenAPI and a role-gated School workspace are included. The cafeteria wallet remains owner-blocked and excluded. Runtime Pest/PostgreSQL and browser acceptance must be confirmed by executed checks on the delivery commit.
### M4 Digital ID — connected workspace candidate

Student/staff dedicated route, permission-specific actions, paginated status, subject and approved-template selection, exact in-session print retry and authenticated PDF preview are implemented in the isolated source candidate. Targeted Node checks passed; PHP/runtime/build, mounted browser, physical printing, artwork and new-tenant UAT remain externally gated. This is not operational acceptance.

### M4 Digital ID — executable acceptance candidate (cycle 1016)

Mounted workspace browser harness and native fresh-school Laravel acceptance are authored; targeted Node checks and Vite fixture compilation passed. Chromium launch/download was unavailable and PHP/Docker were absent, so mounted browser and fresh-tenant runtime results are NOT RUN. Governed PDF approval/verification and owner physical-print evidence procedure are included. No operational module acceptance is claimed; PNG/logo remains owner-blocked.
### 2026-12-11 — Phase 76 fee-plan assignment integrity (source candidate)

The existing Laravel `AssignFeePlan` action previously treated any row with the same tenant-scoped `assignment_key` as a successful replay, even when the actor or request payload differed. It also had no absent-row serialization before create. The source candidate now uses a PostgreSQL transaction advisory lock for the tenant/key identity, persists a canonical SHA-256 request fingerprint in existing assignment evidence, binds exact replay to the original actor and plan/version/account/scope/student/dates/currency/policy, and rejects legacy rows without a fingerprint. New assignment creation locks and validates the published plan and active family account against institution, campus, academic session and currency; a selected student must be active and linked to that family household. Existing immutable fee-plan publication, payment, invoice and ledger paths are unchanged. No migration was needed.

Pest coverage added for exact replay, actor/payload drift, unverifiable legacy replay, foreign institution/session/account and student-household references, plus the HTTP 201 create / 200 replay contract. **Tests not executed:** local `container.exec` returned ClientError even for `pwd`; this is source-only, not repository runtime evidence. Bulk concurrency and proration remain open. The admissions/finance module remains partially connected and unaccepted; fresh tenants stay empty, no legacy import, production NO-GO.

### 2026-12-11 — Supervisor cycle 373 source candidate: bulk assignment and SaaS proration

Fee assignment: Added BulkAssignFeePlan, BulkAssignFeePlanRequest, a route/controller and typed TypeScript/Flutter operations. The batch is bounded to 100 rows and all-or-nothing. Shared advisory lock hashes are acquired in stable order before sorted family-account row locks and the fee-plan lock. Per-row replay remains bound to actor and canonical request fingerprint; a failure on any selected family/student rolls back all new rows. Pest tests extend FeeAssignmentReplayIntegrityTest to 12 cases for exact bulk replay, foreign-institution rollback, duplicate target, independent PostgreSQL advisory-lock sessions and HTTP create/replay status.

SaaS subscription proration: Added a dedicated calculator for monthly/yearly periods, using billing-anchor-relative calendar boundaries, integer minor-unit arithmetic and symmetric half-up rounding. Immediate upgrades/downgrades compute signed remaining-period deltas; next-cycle changes schedule at the actual period end with zero immediate delta. Request-key locks precede absent-row lookup; stable intent checksum preserves exact replay after time advances; period evidence is persisted and stale approval is rejected. Additive migration plus ten Pest cases cover monthly/yearly, leap year, next cycle, replay, drift, stale approval, cycle mismatch, month-end and signed rounding. The existing Phase 2 API operation remains unchanged; no client price is trusted.

Test status: NOT EXECUTED. container.exec returned ClientError for pwd and php -v. GitHub MCP has no workflow-dispatch tool. No Actions workflow was triggered because the repository owner has explicitly protected the free Actions allowance and the repo contract says not to push merely to watch CI. Source review is not runtime evidence. Both Phase 5 and Phase 2 remain operationally unaccepted pending PHP/Pest/PostgreSQL/Valkey execution, Dokploy/browser and approved fresh-data UAT.


### 2026-12-14 — Supervisor cycle 657: phase76 source additions, NOT runtime accepted

- Bulk fee-plan assignment is implemented as a bounded atomic transaction (1–100 rows) with sorted SHA-256 tenant/key advisory locks, sorted family-account locks, a locked plan, exact per-row actor/payload replay, scoped validation, and per-row audit events. The HTTP/API and TypeScript/Flutter contracts are aligned. The fee-assignment Pest file contains 12 cases.
- Platform subscription proration now uses the currently published plan-version price and calculates signed remaining-period deltas for monthly/yearly cycles with integer minor-unit rounding. Request keys are serialized before absent-row lookup; replay is actor-bound; a second pending/scheduled change is rejected; period evidence is retained; stale approvals fail closed. The proration Pest file contains 12 cases.
- Both test files are NOT EXECUTED. container.exec failed with ClientError for pwd, PHP and /bin/sh; the GitHub connector does not expose workflow dispatch. The branch has no workflow run; its Vercel failure is not Pest evidence. No Actions minutes were spent.
- The subscription delta remains quote/approval evidence only; proration invoice/ledger posting, full concurrent HTTP load, runtime/PostgreSQL/RLS and authenticated UAT remain open.
- No staging/main ref was updated; no tenant data was imported or reset; no credential or secret value was recorded.

Static source review for cycle 664: 14/14 explicit read-only source assertions passed. No PHP/Pest execution evidence exists; both Pest suites remain unexecuted.


### 2026-12-14 — Supervisor cycle 667: fee-assignment replay hardening, runtime blocked

- Added versioned replay evidence. New fee assignments persist fingerprint version 2, hashing stable request intent rather than mutable fee-plan/family-account state. Exact retries continue to return the original committed assignment after plan/account status, version or currency changes.
- Existing rows without a version are verified with the previous v1 fingerprint calculation. Rows with no verifiable fingerprint or unknown versions fail closed.
- Added regression cases for v2 replay after mutable reference changes, v1 compatibility, same assignment key in separate tenants, and a mixed bulk batch containing one replay and one new row. Bulk exact-replay now also tests changed plan/account state.
- FeeAssignmentReplayIntegrityTest.php contains 16 authored Pest cases. NOT EXECUTED: container.exec returned ClientError before any command output. No Pest pass is claimed. GitHub Actions were not used under the owner no-Actions direction.

Cycle 667 static source review: 17/17 assertions passed. Runtime acceptance remains blocked; all 16 fee-assignment Pest cases remain NOT EXECUTED.


### 2026-12-14 — Supervisor cycle 668: replay edge hardening, NOT runtime accepted

- Fee-assignment Pest inventory increased from 16 to 22 cases: unknown fingerprint-version fail-closed, different-account key reuse, whitespace-normalized replay, duplicate canonical bulk keys, over-100-row batch rejection and audit fingerprint-version evidence.
- New assignment evidence and immutable audit metadata both persist fingerprint version 2.
- Static source review remains separate from runtime evidence.
- Execution retry: container.exec failed for Bash and direct php -v with ClientError before output. Hostinger Direct search did not expose a general shell/exec operation. GitHub Actions remain unused under the owner's standing no-Actions direction.
- All 22 fee-assignment Pest cases and 12 subscription-proration Pest cases remain NOT EXECUTED.

Cycle 668 source review: 23/23 static assertions passed; all 22 fee-assignment Pest cases and 12 proration cases remain NOT EXECUTED. Do not infer runtime readiness.


### 2026-12-14 — Supervisor cycle 671: audit-bound fee-assignment replay

- Assignment replay now requires matching immutable audit evidence: tenant, action, aggregate type/id, fingerprint version, assignment-key hash and request fingerprint.
- Legacy v1 audit events without a version field remain compatible as version 1. Missing/malformed/mismatched evidence fails closed.
- Added a regression case that alters the recorded audit fingerprint and confirms the assignment key cannot be replayed.
- Fee-assignment suite: 23 authored Pest cases. Subscription-proration suite: 12 authored Pest cases.
- Execution NOT RUN: container.exec returned ClientError before output for Bash and direct php -v. GitHub MCP exposes no workflow-dispatch action; Actions remain unused under the owner's standing no-Actions direction. Hostinger Direct search found no general shell runner. No runtime evidence is claimed.
