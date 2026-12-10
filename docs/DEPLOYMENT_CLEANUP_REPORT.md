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
- GitHub Actions were not dispatched, preserving the repository's free-tier
  minutes policy.
- Local runtime blockage: container.exec returned ClientError before the shell
  command started on two attempts. Therefore Node/npm, Docker Compose, PHP and
  Composer commands could not be executed in this environment. This is an
  environment limitation, not a passing test.
- The Vercel external status/integration cannot be removed with the available
  read-only GitHub status/ruleset access. Exact owner-side action is recorded
  above.

The code, tests and this report are one batched commit on the isolated
chatgpt/* branch. No write was made to staging or main.
