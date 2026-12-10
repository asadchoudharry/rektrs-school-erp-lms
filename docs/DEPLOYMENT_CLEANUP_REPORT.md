# Deployment cleanup — supervisor report

**Status: READY FOR VERIFICATION**

- Repository: asadchoudharry/rektrs-school-erp-lms
- Base branch: staging
- Base commit: f02d0944f7c31514ea45b493ac9fab7a3d98d116
- Work branch: chatgpt/dokploy-vps-vercel-cleanup-20261211
- Deployment target: Dokploy on the project-owned VPS
- Data policy: fresh tenants only; no Smart School/legacy data import

## Vercel finding and exact external blocker

The recursive repository tree contains no vercel.json, now.json, .vercel
directory or Vercel-named GitHub Actions workflow. Repository code search also
found no Vercel deployment config. The harmless .vercel ignore entry remains to
prevent accidental commits of generated metadata; the x-vercel-id diagnostic
header was removed from the Dokploy healthcheck.

GitHub nevertheless reports an external commit status on the current staging
head:

- Context: Vercel
- State: failure
- Description: Deployment has failed — run this Vercel CLI command...
- Target: Vercel deployment URL for commit
  f02d0944f7c31514ea45b493ac9fab7a3d98d116
- Updated: 2026-12-10T14:59:00Z

This status is not produced by any repository workflow or checked-in config.
The connected GitHub route is read-only for repository status/rulesets. Reading
staging branch protection returned HTTP 403; the repository rulesets collection
is empty. The connected route cannot remove an external Vercel GitHub App/project
connection or delete its status check. That external integration must be
disconnected by a repository owner in GitHub/Vercel settings if it is still
installed. No Vercel status was fabricated or overwritten.

## Dokploy/VPS verification

The canonical deployment is compose.dokploy.yaml through Dokploy:

- staging branch, Docker Compose mode, isolated deployment;
- Dokploy/Traefik owns public TLS and routes to internal gateway:8080;
- no published host ports or fixed container names;
- gateway routes Laravel API/health/onboarding/Vite paths to FrankenPHP and
  other paths to the Node/Vinext frontend;
- PostgreSQL uses the baked role initializer; school_app is
  NOSUPERUSER NOBYPASSRLS;
- Valkey is persistent and is the Laravel cache/session/queue endpoint;
- app, migration, queue worker and scheduler are separate services;
- PostgreSQL, Valkey and application storage use stable named volumes.

The competing standalone Caddy Compose file is profile-gated and its old
installer/bootstrap scripts fail closed. The legacy healthcheck delegates to
the Dokploy healthcheck. Dokploy Volume Backups remain the supported backup
path.

## Fresh-data boundary

New tenants start empty. The deployment's conditional system seeder creates
only the optional Starter plan; it does not seed learner/family/enrollment
records. Legacy Smart School import remains disabled and is not part of
deployment or acceptance.

## Executed verification evidence

- Final code commit on the isolated branch:
  `041bd23a86038362f920fb45b738e89ad275c023`.
- Exact-head Source Quality run `48674271112` passed dependency install,
  ESLint (0 errors, 7 warnings), frontend build and **611/611 Node tests**.
  This includes all eight deployment regression tests. The Dokploy Compose
  job passed `docker compose -f compose.dokploy.yaml config --quiet` and
  `bash -n deploy/dokploy/generate-secrets.sh deploy/dokploy/healthcheck.sh`.
- PHP style fast run `48674271141` passed.
- Exact-head Platform Runtime run `48674271334` passed both the runtime
  acceptance gate and the final evidence verifier. Laravel/Pest:
  **482/482 tests passed (3,466 assertions)**. All 93 migrations applied;
  rollback/reapply completed; PostgreSQL application role was
  `school_app|f|f`; application health passed; worker probe was dispatched
  and processed; scheduler health passed; Valkey returned PONG; all five
  persistent runtime services were healthy.
- PostgreSQL RLS inventory: **396 unique tenant tables**, each with RLS
  enabled, FORCE RLS enabled, and the exact canonical `tenant_isolation`
  policy. The migration-derived source manifest also resolved to 396 tables;
  exact source/database set comparison passed.
- Commit-bound evidence artifact:
  `platform-runtime-a3cc75c92ae7dd1beea9258cd0281e8288162d44-48674271334`
  (artifact ID `16469403603`). Its `result.env` records
  `status=passed`, `exit_code=0`, `gate_exit_code=0`,
  `evidence_exit_code=0`, and `checksum_exit_code=0`. All 15 evidence-file
  SHA-256 checks passed. Artifact commit
  `a3cc75c92ae7dd1beea9258cd0281e8288162d44` is the GitHub PR merge
  verification commit; its parents are the `staging` base
  `f02d0944f7c31514ea45b493ac9fab7a3d98d116` and this branch's code commit
  `041bd23a86038362f920fb45b738e89ad275c023`.
- The source-manifest parser fix covers helper-provided tenant columns and
  variable table names in bounded migration loops. The governing Node test
  executes the manifest generator and asserts the previously omitted 12
  cafeteria, question-bank, sports/team and digital-ID tables. Exact equality
  remains enforced; no RLS checks were skipped or weakened.
- New tenants remain empty. No Smart School student, guardian, household or
  enrollment data was imported. No deployment, database write or branch update
  was made to `staging` or `main`.
- The external Vercel status remains an owner-side integration blocker and was
  not changed; it did not block the successful source or runtime gates.

**Final verification: PASS.** Source quality, PHP style, Dokploy Compose,
Laravel/Pest runtime, PostgreSQL/Valkey, forced-RLS inventory and
commit-bound evidence verification all passed.
