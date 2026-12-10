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

## Verification evidence and execution blockage

- Source-contract regression coverage is added to
  tests/staging-deployment-bundle.test.mjs.
- The repository Source Quality workflow already contains the canonical
  docker compose -f compose.dokploy.yaml config --quiet and deployment
  shell-syntax checks; the Platform Runtime workflow remains the authoritative
  Laravel/PostgreSQL/Valkey gate.
- Exact-head draft PR #83 triggered Source Quality run 48661466900 on
  commit 3fcdaefb28e6f232c4c45f1b93ac32710b426e1c. The `dokploy-compose`
  job PASSED: `docker compose -f compose.dokploy.yaml config --quiet` and
  `bash -n deploy/dokploy/generate-secrets.sh deploy/dokploy/healthcheck.sh`
  both exited successfully.
- The same run completed `npm ci --no-audit --no-fund` successfully, then
  `npm run lint` FAILED with 13 errors and 8 warnings. `npm test` was skipped
  by the workflow dependency chain. The lint errors included existing
  React-hooks effect/ref/purity diagnostics in the connected portals and
  question-bank/owner pages, plus one JSX apostrophe; the unused destructuring
  in reconciliation generated two warnings.
- The container runtime was retried twice in this cycle and returned
  `ClientError` before shell startup. Local Node/npm, Docker, PHP and Composer
  therefore remain unavailable; no local test result is claimed.
- Second remediation commit `5e6f5ef085a97646a3b1164a228bedc216906792`
  passed `npm run lint` with 0 errors and 7 warnings. The same Source Quality
  run `48662941543` executed the full `npm test` suite: build completed and
  600 of 611 tests passed. Eleven existing source-contract assertions failed:
  three OpenAPI breadth counts were stale (76 GET/408 operations versus the
  current 128 GET/521 operations), two AI assertions expected live provider/
  promotion behavior that the current code intentionally disables or keeps
  review-required, two academic assertions expected superseded implementation
  details, one communications assertion expected obsolete UI copy, one
  deployment-doc heading assertion, and one additional related parity count.
- Exact-head Source Quality run `48663876451` on commit
  `de29c29739db43edff4ec1aba38cb2cb2585d686` passed `npm ci`, `npm run lint`
  (0 errors, 7 warnings), canonical Dokploy Compose validation and deployment
  shell syntax. `npm test` still had three stale assertions: the exam view's
  returned class/section/subject labels, the expanded dedicated-workspace
  expression, and the required live-smoke acceptance wording. All eight
  deployment regression tests passed.
- The three remaining source assertions are aligned in the next batched
  commit. The Laravel test image's development stage also now sets
  `memory_limit=512M`; the prior Platform Runtime run `48662941546` failed
  after its PHP process exhausted the default 128 MB while loading
  `apps/platform/routes/api.php` for `StaffDigitalIdCardsTest`. This changes
  only the test/development image, not production PHP memory settings.
- Exact-head Source Quality run `48664140320` on commit
  `51d7badcdd43564901f92bb989073f2d33116f08` completed successfully:
  `npm ci`, `npm run lint`, frontend build and all **611/611 Node tests**
  passed (0 failed). This includes all eight deployment regression tests.
  The Dokploy Compose job also passed `docker compose -f compose.dokploy.yaml
  config --quiet` and both deployment shell syntax checks.
- Exact-head Platform Runtime run `48664140215` on the same commit remains
  `in_progress`. GitHub reports its sole job
  `laravel-postgresql-valkey` and step `Execute the runtime acceptance gate`
  as in progress; the evidence-verification and artifact steps have not started.
  The active job has not exposed logs or a completion result, so Laravel/Pest,
  PostgreSQL, Valkey and runtime-evidence acceptance are **not verified yet**.
- The prior runtime attempt `48662941546` failed because the PHP test process
  exhausted the default 128 MB while loading `apps/platform/routes/api.php`.
  The 512 MB development/test-image setting is present in the current commit;
  the active exact-head runtime run is intended to verify that correction.
- Local `container.exec` still returns `ClientError` before shell startup, so
  no local Docker, npm, PHP or Composer execution is claimed. The external
  Vercel status remains owner-blocked and was not touched.
- The Vercel external status/integration remains owner-blocked and is not
  changed by this verification work.

The code, tests and this report are one batched commit on the isolated
chatgpt/* branch. No write was made to staging or main.
