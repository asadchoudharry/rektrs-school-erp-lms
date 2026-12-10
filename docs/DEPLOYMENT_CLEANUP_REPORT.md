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

- Exact-head Source Quality run `48664140320` on code commit
  `51d7badcdd43564901f92bb989073f2d33116f08` passed `npm ci`,
  `npm run lint`, frontend build and all **611/611 Node tests**. The eight
  deployment regression tests passed. Docker Compose validation and Dokploy
  shell syntax also passed.
- Exact-head Platform Runtime run `48664140215` completed with failure after
  the development/test image successfully ran the Laravel test command. The
  512 MB PHP test memory setting took effect: the previous 128 MB exhaustion
  did not recur, and `StaffDigitalIdCardsTest` passed.
- Pest reported **480 passed, 2 failed (3,443 assertions)**. Both failures were
  in `Tests\\Unit\\AcceptanceAggregateWiringTest`. The test resolves the
  repository root as `/app` and reads `/app/scripts/acceptance/*.mjs`, but
  the development Docker stage copied only `apps/platform`. The two
  `file_get_contents` calls therefore returned `false`; this is a missing
  test-image source mount, not a failed acceptance reconciliation or tenant
  data test.
- Commit `869abcf76ad06583315d5ce75fc3f699b90e1845` added the acceptance
  harness to the development image. Review of the PHP test's path calculation
  exposed one further container-layout detail: the source test's four-level
  repository-root calculation resolves to `/` after the Laravel app is copied
  to `/app`. The PHP governing test now falls back to the actual app root
  `/app` when the repository-root script path is absent.
- The deployment-bundle regression now checks the 512 MB development memory
  limit, the acceptance-harness copy, and the PHP test's container-root
  fallback. Production image contents and production PHP memory settings
  remain unchanged.
- Exact-head Source Quality run `48670780812` on commit
  `4fb10764454b74b06fc7dad74cc57b326af460d3` passed ESLint, the build and
  **611/611 Node tests**; PHP style run `48670780908` also passed.
- Platform Runtime run `48670780848` completed the runtime acceptance gate:
  **482/482 Pest tests passed (3,466 assertions)**; all 93 migrations applied,
  rollback and reapply completed, application health passed, worker probe was
  processed, scheduler was healthy, Valkey returned PONG, and the five
  persistent services were healthy. The PostgreSQL inventory contained 396
  unique tenant tables, each with RLS enabled/forced and the canonical policy.
  The artifact recorded `status=passed`, all 15 evidence-file SHA-256 checks
  passed, and the artifact was uploaded as
  `platform-runtime-cd6be538fe4d5d2ba768c5741b00dea681633255-48670780848`
  (artifact ID `16467279219`).
- The final evidence-verification step rejected only the comparison between
  the migration-derived expected tenant-table manifest and the 396-row live
  RLS inventory. This is a real evidence-integrity failure, so runtime is not
  yet accepted. The diagnostic run `48673077360` identified 12 live tables
  missing from the source manifest (384 expected versus 396 actual), with no
  source-manifest tables missing from the live database. The omissions are
  helper-defined or dynamically named table creations: the cafeteria catalog,
  four question-bank tables, sports/teams/team_memberships, and the two digital
  ID print-batch tables.
- The source-manifest parser now resolves tenant columns provided by helper
  methods and table names supplied by literal arrays in `foreach` creation
  loops. A governing Node test executes the generator and asserts all 12
  omitted tables. The evidence verifier continues to require exact equality.
- The 512 MB test memory and container-root acceptance-script fixes are proven
  by the successful full Pest run. The external Vercel status remains
  owner-blocked and was not changed.
- Local `container.exec` remains unavailable with `ClientError` before shell
  startup. GitHub Actions is the execution environment for this verification.
  The external Vercel status remains owner-blocked and was not changed.

The code, regression assertion and this report update are one batched,
non-force commit on the isolated `chatgpt/*` branch. No write was made to
`staging` or `main`.
