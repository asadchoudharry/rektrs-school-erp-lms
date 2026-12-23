# Cycle 420 — cycle-375 empty-tenant recovery closeout

Status: READY FOR VERIFICATION. Branch: `chatgpt/empty-tenant-restore-367`.
Verified base: `1b5ba97e13495b82684f656b14b2d7195c3cdaea`.

## Reverification and fixes

- Re-ran the exact base in a clean detached checkout: four Laravel tests / 38 assertions; two synthetic empty tenants recovered in 1,875 ms; all 396 tenant tables retain canonical forced RLS. Tested source hashes match the base checkout.
- Root cause of both recorded HTTP auth failures: PostgreSQL initialized with Asia/Karachi as its server timezone interpreted Laravel's offset-less UTC token timestamps five hours early. This was not an authorization failure and no security gate was weakened.
- Set the Laravel PostgreSQL connection timezone explicitly to UTC. The recovery harness now deliberately starts its isolated server in Asia/Karachi and verifies that default before testing. Added a regression proving a fresh bearer token authenticates and an expired token is rejected.
- Expanded the recovery command's separate test database to run FreshSchoolEmptyScopeTest, FreshTenantProvisioningReplayTest, FreshSchoolOnboardingTest, FreshSchoolDayOneAcceptanceTest and RestoredDatabaseTimezoneTest. All 16 tests / 219 assertions pass, including the two previously failing real bearer-token HTTP flows.
- Fixed the three onboarding lint errors: invitation-fragment state updates use React transitions in both existing claim entry points; the initial-academics apostrophe uses JSX escaping. Fragment cleanup still happens immediately, and markup, classes, copy, fields and workflows stay identical.

## Executed final checks

- Expanded synthetic PostgreSQL recovery: PASS, 1,904 ms, source and restored learner/family/import counts all zero, exact records/receipts/replay and 396 forced-RLS tables match; private cluster cleanup verified.
- Focused Node recovery/runtime/owner/Docker capability suites: 43 passed (including two project-truth checks).
- Changed-file ESLint, Pint, Larastan, Laravel TypeScript, Laravel Vite production build, root frontend build, root artifact validation and git diff whitespace checks: PASS.
- The compact evidence file binds the tested configuration/script/regression hashes: [empty-tenant-recovery-420.json](acceptance/empty-tenant-recovery-420.json).

## Recorded full-suite/lint triage

Clean base full source: 615 tests, 605 pass, 10 fail. Candidate: 618 tests, 608 pass, the SAME 10 fail. The three additional Docker capability tests pass. Every remaining failing test file is byte-identical to the base. They cover existing analytics/AI assertions, question-bank/exam selectors, mobile/release/student-care route-count assumptions, academic route selection and communication approval assertions; none touches this item's timezone, empty-scope, onboarding HTTP or restore controls. Each test, source hash and disposition is in the evidence JSON.

Clean base full lint: 13 errors, 8 warnings. Candidate full lint: 10 errors, 8 warnings. The remaining errors are in unchanged merchant-gateway, LMS communications, parent/staff/teacher portals, subject offering and question-bank code. All changed onboarding/recovery files pass ESLint. These unrelated modules were not modified for a restore/onboarding closeout.

## Precise Docker limitation

Executed `node scripts/acceptance/docker-capability.mjs`: exit 2, BLOCKED, `docker executable absent (ENOENT)`; uid 1000, no `/var/run/docker.sock`, effective capabilities zero, seccomp mode 2. Executed the canonical `scripts/runtime-acceptance.sh` against base 1b5ba97e: exit 127 at line 71, `docker: command not found`. The process never reached any container, migration or worker operation.

The new read-only probe has regression coverage: CLI absence cannot pass; explicit or remote endpoints are never contacted; CLI presence alone does not certify a daemon. It never installs Docker, starts a daemon or changes context. This environment result precisely records the remaining container gate; it does not claim live Docker/Valkey/worker/scheduler, production volume/object/PITR restore or production acceptance. The actual isolated native PostgreSQL backup/restore regression passed independently with synthetic data only.

Workspace maintenance removed the earlier scratch checkout/runtime. Recovered this same branch from GitHub and rebuilt local free tooling. Connected GitHub identity remains `asadchoudharry`; no staging/main write, account change, live-route change, paid service, real PII, credentials or legacy import.
