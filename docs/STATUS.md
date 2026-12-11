# Project status

Last updated: 3 December 2026.

**Update 2026-12-03 (Lane 1 foundation check).** The checkpoints 73–75 code
is landed on the `staging` branch (tip
`e46c5e2250ceac5c55d8e56e819d9f6a8c581d17`, 2026-10-13; verified
2026-12-03). The statement further below that committed features "cannot
execute in this sandbox" is superseded for the Laravel test gate: the
canonical local gate executed end-to-end on 2026-12-03 (PHP 8.5.13,
PostgreSQL 16, Redis-protocol store standing in for Valkey, local
`school_test` database) — Pint PASS (763 files), Larastan no errors,
**144 tests / 1,276 assertions: 143 passed, 1 failed**
(`FreshSchoolOwnerClaimTest` — expected 422, received 429 on a repeated
login attempt; reproduces in isolation; recorded as a finding, not yet
fixed). The Docker-runner `scripts/runtime-acceptance.sh` evidence and all
seven external acceptance-gate groups remain open; production state
remains **NO-GO**.

Production release state: **NO-GO**. Seven external acceptance-gate groups
remain open: integrated runtime, approved production data, providers/devices,
mobile devices and stores, security/performance/accessibility, backup/restore,
and authenticated UAT/cutover. No completion percentage is inferred from
source or interface coverage.

Functional completion audit: **0 operational modules accepted**. The Laravel
source now declares 348 API operations, including 23 read operations. The
hosted React product is primarily a review/rehearsal surface, but its SIS and
academics workspaces now have authenticated runtime adapters for student,
household, lifecycle, portal, attendance, timetable, exam/result and report
read/write journeys. Finance, LMS and operations remain disconnected. Database, write API,
read API, connected role UI, executable runtime and approved data are now
tracked as separate completion layers in the Delivery Center and
`docs/FEATURE_COMPLETION_AUDIT.md`.

## Completed through this checkpoint

- Added a compact machine-readable project registry, human chronicle and
  module-scoped context command so future work can resume without replaying the
  full chat history.
- Added five institution/teacher-scoped academic read models with current
  tenant membership checks, pagination, capability disclosure and report
  storage-path suppression.
- Connected the academic workspace to authoritative attendance, timetable,
  exam/result and report commands while retaining clearly labelled rehearsal
  mode when no runtime is attached.
- Aligned OpenAPI, TypeScript and Flutter clients with the new read surface and
  added adversarial source guards for tenant, teacher and ephemeral-credential
  boundaries.

- Connected institution-scoped campuses, academic sessions, programs, classes,
  sections, capacity and active-enrollment totals to the SIS structure screen.
- Connected promotion, transfer, withdrawal, graduation and re-admission to
  their real exact-replay Laravel commands with enrollment ID/version
  preconditions and server-reloaded results.
- Added forced-RLS, exact-replay student/guardian portal identities and a
  minimum-disclosure signed-in portal read that cannot enumerate the SIS
  directory.
- Added OpenAPI, strict TypeScript and Flutter parity for structure and portal
  reads and portal-identity administration.
- Connected the SIS student register, enrollment and profile-correction screens
  to the Laravel token and tenant-context contract without persisting the
  operator password or bearer token in browser storage.
- Added maker-checker household transfer with student/source/target version
  locks, target-guardian authority checks and atomic household membership
  evidence.
- Added non-destructive duplicate-student canonicalization: the duplicate row
  and its history remain preserved behind a tenant-scoped canonical alias.
- Added household, household-transfer and duplicate-case read queues across
  OpenAPI, TypeScript, Flutter and the connected web workspace.
- Added a fail-closed browser API policy: deployed Laravel runtimes must set
  `FRONTEND_ORIGINS` to the exact approved web origins; wildcard origins are
  not accepted.

- Verified and hashed the newly supplied Smart School 7.2 and Waveor archives.
- Audited 39,229 Smart School core files and the 7.2 updater without modifying
  the originals.
- Catalogued 196 core tables, 236 controllers, 1,796 public actions, 154
  models, 852 views, 30 permission groups, 244 permission categories and 466
  role-permission assignments.
- Expanded the combined action map from 1,052 to 2,848 rows.
- Audited Waveor 3.0.6: Laravel 12, Filament 4, 31 migrations, 10 Filament
  resources and 27 tests.
- Produced 13 explicit Waveor adaptation decisions.
- Identified a bundled Firebase service-account private key by key names,
  quarantined it, and copied no value.
- Replaced the former core/Waveor missing-source blockers with the remaining
  production-data and runtime acceptance gates.
- Added a live implementation Delivery Center with completed, active and
  remaining phases.
- Added source-completion slices for SIS lifecycle, academic operations,
  admissions/finance, learning delivery and operational modules while
  preserving every runtime gate.
- Added a Phase 8 Intelligence workspace and source boundary for versioned
  analytics, explainable learner signals, supervised role assistants,
  multilingual evaluations and signed extensions.
- Completed the Phase 8 source slice with cited aggregate retrieval, provider
  budgets/circuit breaking, adversarial promotion suites, extension security
  scans, verifiable credentials and country/specialist pack activation.
- Added the Student Wellbeing, Safeguarding & Behaviour Control Center with
  minimum-disclosure care records, governed decisions and exact reconciliation.
- Added the Learner Portfolio, Career, Alumni & Placement Control Center with
  verified evidence, fair opportunities, provider-bound outcomes, consent-safe
  alumni transition and exact reconciliation.
- Added the Curriculum, Lesson Planning & Academic Quality Control Center with
  versioned outcomes, governed lesson plans, delivery evidence, independent
  observation, bounded recovery, annual calendar and exact reconciliation.
- Added a reproducible Laravel/PostgreSQL/Valkey runtime baseline with locked
  PHP and frontend dependencies, complete Laravel configuration, pinned
  container services and a single CI acceptance command.
- Replaced transaction-local tenant settings in HTTP and queue paths with an
  explicitly cleared PostgreSQL session scope.
- Bound every tenant-scoped route to verified membership or an approved
  support session, with token-bound invitation and accepted-membership MFA
  entry exceptions.
- Added forced-RLS, non-superuser, HTTP, Eloquent, raw SQL, tenant-cache and
  Valkey queue-worker acceptance coverage using synthetic tenants only.
- Hardened the fail-closed runtime evidence promotion verifier so it rejects
  failed, stale, incomplete, privileged, missing-RLS, failed-Valkey, tampered,
  partial-migration, policy-drift, mutable-image, stale-compose or missing
  persistent-service/worker proof.
- Bound worker and scheduler health to their real PID 1 commands, upgraded RLS
  evidence to exact normalized predicates, digest-pinned every external image,
  restored repository-wide Pint and removed source-percentage release claims.
- Replaced global school-role authorization for wellbeing, family engagement,
  campus safety, career/alumni and curriculum operations with the selected
  tenant membership permission, plus an executable foreign-tenant attack.
- Removed the direct-action platform-superadmin bypass: tenant Gates now require
  the request-scoped grant produced only after a current tenant-approved support
  session passes scope and expiry checks.
- Bound fee-plan maker identity to the authenticated server actor, required a
  different publisher over an exact frozen payload, serialized concurrent
  first-stage requests with a PostgreSQL transaction advisory lock, locked
  invoice references to the tenant/institution/household and published plan,
  and removed client-supplied totals in favor of overflow-safe integer derivation.
- Added the secure authentication and first-operator boundary: one-time
  advisory-locked bootstrap without default or command-line secrets, encrypted
  TOTP with replay prevention, hashed one-use recovery codes, expiring Sanctum
  tokens, tenant-bound abilities, generic lockout responses, revocation,
  append-only authentication evidence and fresh MFA for platform panel sessions.
- Hardened invoice posting with absent-row advisory serialization, canonical
  request fingerprints, conflicting-replay rejection, tenant/institution-bound
  server numbering and one-transaction number/document/ledger evidence.
- Fixed the admission and payment idempotency writes that previously omitted
  the required UUID/expiry fields and attempted to write a nonexistent
  `updated_at` field.
- Hardened payment collection with durable canonical request fingerprints,
  fail-closed legacy replay keys, institution-owned receipt sequences,
  deterministic account/currency invoice locks, checked integer allocation
  sums and one-transaction payment/allocation/balance/ledger evidence.
- Hardened gateway-event intake with absent-row advisory serialization,
  canonical payload-drift rejection, bounded event identities, validated paid
  evidence, server-resolved receipt sequences and fixed-length derived payment
  idempotency keys.
- Hardened admission intake with exact-request replay fingerprints, fail-closed
  legacy keys, institution/campus/session reference locks, active-identity
  serialization and one transaction-bound server application number.
- Added atomic accepted-application conversion: the submitted DOB is persisted;
  generic status transitions cannot bypass record creation; tenant-scoped
  student/household/family-account numbers are server allocated; one
  unambiguous guardian household and family account may be reused for siblings;
  student, enrollment, lifecycle, application event, audit and durable exact-
  replay receipt commit or roll back together. Legacy partial conversions fail
  closed.
- Hardened direct SIS enrollment with a forced-RLS durable receipt, exact
  payload-and-scope replay, absent-key advisory serialization, fail-closed
  legacy keys, tenant-owned student and household number allocation, scoped
  session/section locks, deterministic roll-number protection and a learner
  identity lock shared with admission conversion. Student, guardian, household,
  enrollment, lifecycle, number and audit evidence now commit or roll back once.
- Hardened promotion, transfer, withdrawal, graduation and re-admission through
  one forced-RLS durable lifecycle receipt, absent-key plus per-student advisory
  serialization, exact transition/payload/scope replay, fail-closed legacy
  keys, explicit current-enrollment ID/version preconditions, institution-bound
  session/section/date and roll locks, meaningful transfer/promotion targets and
  terminal graduation. Only withdrawn learners may be re-admitted; every
  enrollment close/create, lifecycle event and audit record commits once.
- Added the first read-and-correction completion slice for SIS: paginated
  tenant/institution-scoped student list and detail endpoints; household,
  guardian, enrollment and lifecycle context; versioned student/guardian/
  household profiles; encrypted exact-replay correction requests; one pending
  request per learner; separate approval; stale/no-op and duplicate identity or
  guardian-contact rejection; checksum-only audit evidence; OpenAPI and strict
  TypeScript parity; and an explicit frontend correction workspace whose hosted
  data remains labelled illustrative until the runtime is connected.

## Active engineering slice

The active engineering program has moved from isolated write hardening to
complete functional slices. Every module must now close read/query APIs and
connected role UI in addition to its existing schema and command contracts.
SIS student directory, enrollment, profile correction, household transfer,
duplicate governance, academic structure, all five lifecycle commands and
student/guardian portal views form the first complete source-connected slice;
their real PostgreSQL feature execution and hosted-to-Laravel acceptance remain
pending.

The executable platform runtime baseline now includes:

- Composer and npm lockfiles plus bootable Laravel configuration;
- digest-pinned PHP 8.5/FrankenPHP, Composer 2.10, Node 24, PostgreSQL 17 and
  Valkey 9 images;
- a non-superuser, `NOBYPASSRLS` application database role;
- an exact source-derived migration name/hash manifest and tenant-table
  manifest;
- one canonical forced-RLS policy on every table containing `tenant_id`;
- tenant scope lifecycle shared by HTTP middleware and background jobs;
- synthetic cross-tenant model, SQL, HTTP, cache and queue acceptance tests;
- persistent FrankenPHP app, Valkey worker and scheduler lifecycle checks;
- final-migration rollback and reapply checks; and
- a dedicated CI workflow invoking one reproducible acceptance command and
  retaining commit-bound success/failure evidence for 90 days; and
- a commit/run/checksum-bound promotion verifier with positive and adversarial
  fixtures, executed before any runtime evidence can be accepted.
- a public rate-limited token boundary, MFA-verified platform authority,
  membership-derived tenant tokens and a one-time first-owner command.

## Important boundary

The current source passes the complete 403/403 non-rendered JavaScript source
regression, including dedicated SIS read/profile-correction/connected-
governance, structure, lifecycle and role-portal controls,
7/7 dedicated direct-enrollment controls, 7/7 dedicated conversion controls,
24/24 combined admissions/finance controls, root lint and the strict SIS
generated-client type check. The current verified production build, artifact
validation and rendered product test raise the full gate to 404/404. The previously
accepted finance boundary passed 5/5 PHP unit tests with 31 assertions and 8/8
payment/gateway-delta PHP syntax checks. Admission submission and conversion
PostgreSQL exact-replay, duplicate, foreign-reference, rollback, sibling-reuse,
direct/admission cross-path learner identity, roll collision and single-number
features are committed but cannot execute in this sandbox
because it has neither the locked Composer runtime nor a Docker daemon. The
integrated migration/RLS/Valkey queue gate has therefore **not** executed here.
Backend Phase 1B therefore remains **in progress** until the committed runtime
acceptance command succeeds in CI or another Docker-capable runner.

The current Sites interface is a product and delivery review surface. Its
illustrative school records are not represented as connected production data.

## Next executable slice

1. Execute the new bootstrap, login, lockout, MFA replay, revocation and
   foreign-tenant authentication features in the Docker-capable runner.
2. Run `bash scripts/runtime-acceptance.sh` in that runner.
3. Preserve its migration, membership-bound authorization, finance integrity,
   forced-RLS, queue and rollback/reapply evidence.
4. Run official live-provider, SCORM, xAPI/LRS and LTI 1.3 fixtures.
5. Bind channel adapters, certificate renderer and tenant-isolated object
   storage with malware scanning and signed expiry.
6. Reconcile an approved sanitized Smart School database and prove rollback.
7. Execute the Phase 7 operational schema, RLS, payroll/custody concurrency and
   device replay tests without marking runtime gates complete prematurely.
8. Complete extended HR, library, transport, hostel, procurement/assets and
   front-office service workflows, then reconcile approved sanitized data.
9. Execute Phase 8 PostgreSQL/RLS and approved OpenAI/BI/evaluation fixtures,
   then complete credential, country-pack and specialist-pack extensions.
10. Execute the career/alumni migrations with approved Student CV and alumni
   data, provider verification, portfolio/application concurrency, consent
   withdrawal, mentorship expiry and authenticated career/alumni acceptance.
11. Execute curriculum-quality migrations with approved Lesson Plan, syllabus,
    topic and Annual Calendar data; bind authority policy, resource scanning,
    concurrent approvals and authenticated teacher/HOD acceptance.
