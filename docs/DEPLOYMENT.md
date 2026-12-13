# Deployment foundation

## Single supported staging target

The only supported staging deployment is **GitHub → Dokploy → the project-owned
VPS**. Vercel is not a supported deployment target and no Vercel deployment
configuration or workflow is checked into this repository. A Vercel status
check is external to this application's deployment path.

- Source repository: asadchoudharry/rektrs-school-erp-lms
- Deployment branch: staging
- Stable source baseline: main
- Canonical Compose file: compose.dokploy.yaml
- Dokploy domain target: gateway:8080
- Public TLS owner: Dokploy/Traefik
- Internal routing: Caddy gateway → Laravel app or Vinext frontend

The canonical Compose file does not publish host ports or set
container_name. Dokploy owns ingress and injects its routing labels/network.
Do not add manual Traefik labels or bind host ports 80/443.

## Runtime topology

compose.dokploy.yaml defines the complete persistent VPS service graph:

- gateway: internal Caddy router, exposed to Dokploy on container port 8080;
- frontend: Node 24 / Vinext standalone server;
- app: Laravel 13 / PHP 8.5 FrankenPHP runtime;
- postgres: PostgreSQL with a dedicated non-superuser school_app role;
- valkey: persistent Redis-protocol cache/session/queue service;
- migrate: one-shot schema migration and conditional system-plan seeding;
- worker: persistent Laravel queue consumer;
- scheduler: persistent Laravel scheduler.

PostgreSQL, Valkey and application storage use stable named volumes. The
PostgreSQL initialization script explicitly sets NOSUPERUSER and NOBYPASSRLS
for school_app. Laravel connects to PostgreSQL and Valkey over the internal
Compose network. The migration seeder creates only the optional Starter plan
when self-service onboarding is enabled; it does not seed school or learner
records.

## Retired deployment paths

compose.staging.yaml is retained only as historical reference. Every service
is gated behind the explicit legacy-standalone Compose profile, so a normal
Compose start cannot bind host ports 80/443 or compete with Dokploy/Traefik.
The former deploy/staging/install.sh and owner-bootstrap helper fail closed.
The legacy healthcheck delegates to the Dokploy healthcheck; the legacy backup
helper requires an explicit opt-in and is not for Dokploy-managed volumes.

Use INSTALL-DOKPLOY.md for the only supported staging setup. Do not deploy
compose.staging.yaml alongside the Dokploy stack.

## Fresh SaaS data boundary

Every new tenant starts with zero students, households, guardians and
enrollments. Smart School files are feature/schema references only. Legacy
students and related records are never imported, and no legacy migration is a
release prerequisite. Fresh-data acceptance uses newly entered school records
and synthetic QA fixtures.

## Staging live evidence

The repository source gate in .github/workflows/source-quality.yml validates
the canonical Dokploy Compose configuration and deployment-script shell syntax.
The canonical .github/workflows/platform-runtime.yml executes
scripts/runtime-acceptance.sh and verifies its commit-bound PostgreSQL,
forced-RLS, Valkey, worker, scheduler and image evidence with
scripts/verify-runtime-evidence.sh.

On a push to staging, .github/workflows/staging-live-smoke.yml waits for the
source-bound release marker to match the live origin, then runs the Dokploy
healthcheck for Laravel /up and the frontend. A repository runtime pass does
not prove live Dokploy deployment; a live smoke pass does not prove
authenticated owner/role UAT or production readiness. This evidence also does
not prove approved data, provider/device conformance, authenticated role UAT or
production readiness.

For live staging acceptance verify:

1. Dokploy is tracking the exact approved staging commit.
2. migrate completed successfully.
3. gateway, frontend, postgres, valkey, app, worker and scheduler are healthy.
4. bash deploy/dokploy/healthcheck.sh passes from a trusted network.
5. The public release marker matches the expected checkpoint/source digest.

## Backups, rollback and release

Configure Dokploy Volume Backups for PostgreSQL and application storage and
prove restore into an isolated environment before accepting real tenant data.
Never reset an existing volume as part of deployment cleanup.

1. Build immutable images from an approved source commit.
2. Verify dependencies, source quality and canonical PostgreSQL/Valkey runtime.
3. Back up persistent data and verify the restore point.
4. Apply backward-compatible schema migrations.
5. Deploy app, worker and scheduler images.
6. Verify the release marker and public health endpoints.
7. Complete fresh-data, provider/device, security, performance, accessibility
   and authenticated role UAT before production cutover.

Application rollback uses the previous immutable release. Database schema
changes follow expand/migrate/contract; destructive contraction is a later
release after rollback authority is retired. Production remains NO-GO until its
separate acceptance gates pass.
