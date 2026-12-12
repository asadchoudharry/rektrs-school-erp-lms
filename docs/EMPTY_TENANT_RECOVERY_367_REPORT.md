# Cycle 367 — empty-tenant onboarding and synthetic recovery

Cycle-375 follow-up closed in [cycle-420 report](EMPTY_TENANT_RECOVERY_420_REPORT.md): UTC/auth fix, expanded tests, scoped lint fixes and precise Docker evidence. Historical results below remain unchanged.

Status: READY FOR VERIFICATION (local slice). Branch: `chatgpt/empty-tenant-restore-367`.
Base: `f02d0944f7c31514ea45b493ac9fab7a3d98d116`. No staging/main write or deployment.

## Delivered

- Empty-school evidence rejects unset, foreign and nonexistent tenant scopes; forced-RLS zeroes cannot certify another tenant as empty.
- One opt-in command creates its own SCRAM-authenticated, loopback-only PostgreSQL cluster, migrates a disposable database and provisions two synthetic schools through `ProvisionTenant`.
- Native invite/claim, academic configuration, launch readiness and confirmed activation complete for one school; the other retains its four provisioning steps. Both have zero learners/families/enrollments/imports.
- Real custom-format `pg_dump` and `pg_restore` recover the database independently. The local backup operator alone can dump all forced-RLS tenants; application verification remains `school_app` (neither superuser nor BYPASSRLS).
- Restored row counts and SHA-256 fingerprints match every tenant table and global provisioning receipts; configuration, numbering, approval/audit records, replay, import rejection, incomplete/reactivation rejection and cross-tenant/unscoped isolation are checked. Source truth is rechecked after restore.
- Canonical source-derived tenant inventory now detects literal foreach declarations and same-migration Blueprint helpers: 12 previously omitted tables are included. It exactly matches all 396 actual tenant tables and their policies.
- Generated cluster, archive and ephemeral test configuration are removed before PASS evidence is written. No external database, backup or legacy archive is accepted as input. No UI changes or paid services.

## Executed evidence

- Local PHP 8.4.27, PostgreSQL 17.12, Node 24.
- `REKTRS_SYNTHETIC_RECOVERY=yes node scripts/acceptance/empty-tenant-recovery.mjs <new-report.json>`: PASS; actual recovery 1,810 ms against 120,000 ms limit; cleanup verified.
- Laravel `FreshSchoolEmptyScopeTest` and `FreshTenantProvisioningReplayTest`, run in the harness's separate test database: 4 passed, 38 assertions.
- Targeted Node recovery/inventory/canonical runtime-evidence verifier and platform baseline: 28 passed (21 recovery/verifier plus 7 platform baseline).
- Changed-file ESLint, Pint, Larastan and `git diff --check`: PASS.
- Root frontend build (within `npm test`): PASS.
- Compact evidence with tested-file hashes: [empty-tenant-recovery-367.json](acceptance/empty-tenant-recovery-367.json).

## Exact baseline blockages reported to supervisor

- Full root source suite: final rerun 615 tests, 605 passed, 10 failed (initial run 613/603/10 before the inventory regressions). Failures are existing route-count/AI/exam/shared-route/communication assertions in unchanged files. Full root lint: 13 errors, 8 warnings in unchanged source (question-bank refs, initial-academics JSX and existing warnings). The changed files pass ESLint.
- Broader existing onboarding suites: `FreshSchoolOnboardingTest.php:343` expected 403, received 401; `FreshSchoolDayOneAcceptanceTest.php:82` expected 201, received 401. These are not counted as passing evidence; native domain onboarding/activation and the four focused Laravel tests pass.
- Docker unavailable: canonical container/worker/scheduler/Valkey gate not run. This local PostgreSQL regression does not replace it, authenticated owner/browser UAT, production volume/PITR/object-store restoration or production acceptance.
- Initial Unix socket creation was forbidden by this workspace; the harness uses its own authenticated random-port loopback cluster instead.

GitHub MCP identity: `asadchoudharry`. Initial identity call lacked `link_id`; corrected to its explicit connected link. `SUPERVISION.md` and engineering skill returned 404 on stale main; current staging engineering contract was read. No account switch. One batched commit; no Actions dispatch.
