# Platform runtime baseline acceptance

Last updated: 12 August 2026.

## Decision

The reproducible runtime package is source-complete, but R1 remains **in
progress** until the integrated PostgreSQL/Valkey acceptance command succeeds
in a Docker-capable runner.

The first Dokploy staging run on 12 August reached migration discovery and
created Laravel's migration repository table. Application migrations did not
start because PHP 8.4 reported six global-namespace `use RuntimeException;`
imports as ineffective and Laravel promoted the warning to an exception. The
imports are now removed, throws use explicit `\RuntimeException` references,
and a full-directory regression test prevents recurrence. This is a resolved
source blocker, not runtime acceptance; corrected-image redeployment is pending.

## Implemented boundary

- Locked Composer and npm dependency graphs.
- Bootable Laravel 13 runtime configuration and public entry point.
- Digest-pinned PHP 8.5/FrankenPHP, Composer 2.10, Node 24, PostgreSQL 17
  and Valkey 9 images.
- Dedicated `school_app` database role with `NOSUPERUSER` and `NOBYPASSRLS`.
- A source-derived manifest for every migration name and SHA-256 hash (43 in
  the current source), checked byte-for-byte during evidence promotion.
- A source-derived tenant-table manifest (355 tables in the current source).
- Exactly one canonical permissive `FOR ALL` policy, exact normalized
  `USING`/`WITH CHECK` predicates, plus enabled and forced row-level security
  on every table containing `tenant_id`.
- Session-scoped tenant setting with explicit cleanup in HTTP middleware and
  every tenant-aware background job.
- Membership or approved-support-session authorization on every ordinary
  tenant-scoped route.
- Token-and-recipient-bound invitation entry plus accepted-membership-bound
  MFA entry; header-only tenant selection is never sufficient.
- Tenant-keyed cache wrapper.
- Synthetic Eloquent, raw SQL, HTTP, cache and Valkey queue-worker isolation
  tests plus a receipt created by a separately running persistent worker.
- Persistent FrankenPHP application, queue-worker and scheduler process
  lifecycle and health evidence.
- A fresh, commit/run-isolated Compose project with volume cleanup before and
  after every acceptance run.
- One CI command covering build, migrations, Laravel boot, Pint, PHPStan,
  Pest, last-migration rollback and migration reapply.
- Commit-bound success/failure evidence with complete gate output, service
  state and logs, immutable image identities, exact migration and RLS
  inventories, role proof, app/scheduler/worker receipts, Valkey health and
  SHA-256 checksums retained by CI for 90 days.
- A fail-closed promotion verifier that rejects failed, stale, incomplete,
  tampered, partial-migration, policy-drift, mutable-image, stale-compose or
  missing persistent-service/worker evidence before R1 can be promoted.

## Executed in this checkpoint

| Gate | Result |
| --- | --- |
| Composer dependency installation | Passed |
| Laravel boot | Passed on Laravel 13.23 / PHP 8.5 |
| Application route discovery | Passed, 325 routes |
| Frontend TypeScript and Vite build | Passed |
| Pint | Passed across the complete Laravel source tree |
| PHPStan level 6 | Passed against the committed historical-debt baseline; four obsolete finance findings removed and new errors fail |
| PHP unit tests | Passed, 5 tests / 31 assertions |
| Complete source and compiled-site regression | Passed, 358/358 |
| Authentication bootstrap/token source controls | Passed 5/5; Laravel/PostgreSQL feature execution pending Docker-capable runner |
| PostgreSQL migrations and forced-RLS attacks | Pending Docker-capable runner |
| Valkey queue lifecycle | Pending Docker-capable runner |
| Last-migration rollback/reapply | Pending Docker-capable runner |
| Evidence promotion verifier | Passed 16/16 adversarial controls, including rejection of failed, stale, tampered, pending/partial-migration, privileged-role, missing/drifted-RLS, canonical-token-plus-`OR true`, failed-Valkey, local/stale-compose, missing-service, mutable-image and missing-worker fixtures |

The local no-Docker execution also failed closed with exit `127` and produced
all 15 required evidence files with a checksum-valid `failed` manifest. This
proves failure capture only; it is not promotable runtime evidence.

No SQLite fallback, privileged database role, skipped PostgreSQL acceptance or
production school data is permitted in this gate. The adversarial HTTP case
authenticates Tenant A's actor, supplies Tenant B's header and requires `403`
with no student lifecycle side effect.

## Reproducible command

```bash
bash scripts/runtime-acceptance.sh
```

R1 may be marked complete only when that command exits successfully and its
service diagnostics, test result and migration status pass the commit- and
workflow-bound verifier:

```bash
bash scripts/verify-runtime-evidence.sh artifacts/runtime-acceptance "$GITHUB_SHA" "$GITHUB_RUN_ID"
```

The verifier is a promotion control, not substitute runtime evidence. It never
turns the current failed local artifact or a synthetic fixture into an R1 pass.

The rollback command proves that the final migration can be rolled back and
reapplied. It is not a claim that every RLS change made to older tables is
restored to its pre-migration state by the final migration's `down()` method.
