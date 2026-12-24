# Deployment and release readiness

## Branch and deployment contract

- `main`: stable approved source baseline.
- `staging`: Dokploy auto-deployment branch for `staging.rektrs.com`.
- `feature/*`: isolated development branches; must not auto-deploy.
- Dokploy uses `./compose.dokploy.yaml`, Docker Compose mode, isolated deployment and routes the domain to `gateway:8080`.

Read `INSTALL-DOKPLOY.md` before changing live staging configuration.

## Persistent staging topology

`compose.dokploy.yaml` owns:

- `gateway`;
- `frontend`;
- `postgres`;
- `valkey`;
- one-shot `migrate`;
- Laravel `app`;
- persistent queue `worker`;
- persistent `scheduler`;
- named PostgreSQL, Valkey and application-storage volumes.

Do not publish host 80/443 from this Compose file or add manual Traefik labels when Dokploy owns ingress.

## Repository runtime evidence

The authoritative runtime workflow is `.github/workflows/platform-runtime.yml`.
It executes `scripts/runtime-acceptance.sh`, verifies evidence with `scripts/verify-runtime-evidence.sh`, and retains commit/run-bound artifacts.

A passing run is expected to prove at minimum:

- exact migration manifest/status;
- PostgreSQL connection;
- non-superuser/non-`BYPASSRLS` application role;
- exact tenant-table forced-RLS inventory;
- app, PostgreSQL, worker, scheduler and Valkey health;
- persistent worker processing receipt;
- scheduler command inventory;
- immutable image identities/digests;
- commit/run-bound checksummed evidence.

Do not replace this with a weaker direct `composer test` job and call it equivalent.

## Live Dokploy evidence

Repository CI does not prove the live staging origin. For staging acceptance, verify directly:

1. Dokploy deployment points to current `staging` commit.
2. `migrate` completed successfully.
3. `postgres`, `valkey`, `app`, `frontend`, `gateway`, `worker`, `scheduler` are healthy.
4. `bash deploy/dokploy/healthcheck.sh` succeeds from a trusted network, proving `/up` and frontend reachability.
5. Capture deployment/log evidence without exposing secrets.

Checkpoint 66 adds a deterministic public `/.well-known/rektrs-release.json`
marker derived from `docs/project-memory.json` plus
`.github/workflows/staging-live-smoke.yml`. Treat a live checkpoint as verified
only when the live marker exactly matches the expected marker and `/up` plus
the frontend succeed. This proves the checkpoint reached staging, not an exact
Git SHA when the deployment platform does not expose one.

If direct origin access is unavailable and no retained live-smoke run exists,
state **not verified** rather than inferring success from GitHub.

## Backup and rollback

Before importing approved school data:

- configure Dokploy volume backups for PostgreSQL and application storage;
- prove restore into an isolated environment;
- retain rollback authority and evidence.

Before production cutover read `docs/runbooks/CUTOVER_AND_ROLLBACK.md`. Immediate rollback conditions include cross-tenant access, ledger drift, critical auth/payment truth failure, lost backup/checkpoint, non-idempotent duplicate writes, or corruption of learner/grade/attendance/custody/device truth.

## External gates that remain distinct

Do not collapse these into repository or staging status:

- fresh tenant setup and newly created school-data acceptance (legacy import is excluded);
- official provider/device conformance;
- authenticated browser/device role UAT;
- security, performance and accessibility acceptance;
- backup/restore and disaster-recovery proof;
- Flutter signing/store acceptance;
- separately approved production cutover.

