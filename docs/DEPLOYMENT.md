# Deployment foundation

## Current artifact

The current deployable artifact is an interactive, demo-labelled front-end and
the audit/documentation foundation. It contains no production school data and
must not be presented as the rebuilt ERP backend.

## Checkpoint 61 staging bundle

`compose.staging.yaml`, `deploy/staging/` and `INSTALL-STAGING.md` provide the
self-hosted staging path for `staging.rektrs.com`. The bundle runs the Vinext
review interface and Laravel API behind one automatic-HTTPS gateway, with
PostgreSQL, Valkey, migrations, queue worker, scheduler, persistent storage,
first-owner MFA bootstrap, health checks and backups. Secrets are generated on
the target VPS and are never shipped in the archive.

Installing the bundle opens runtime acceptance; it does not itself satisfy
approved-data, provider/device, security, restore or authenticated-UAT gates.

## GitHub to Dokploy staging path

`compose.dokploy.yaml`, `docker/gateway/`, the baked PostgreSQL initialization
image and `INSTALL-DOKPLOY.md` are the canonical deployment path for the private
GitHub repository. Dokploy follows the `staging` branch, terminates TLS with
Traefik and routes `staging.rektrs.com` to the internal gateway on port `8080`.
The Compose file publishes no host port and mounts no repository file at
runtime, so Git auto-deploys cannot blank a gateway or initialization file.

The `main` branch remains the stable baseline. Changes move through an isolated
feature branch and source/runtime gates before reaching `staging`; promotion to
`main` follows staging UAT. Database migrations must remain backward-compatible
with the previous accepted image until rollback authority is retired.

## Target environments

| Environment | Purpose | Data policy |
| --- | --- | --- |
| Local | Developer feedback, contract tests, migration dry runs | Synthetic or approved sanitized fixtures only |
| Staging | Release candidate, restore and reconciliation drills | Sanitized production-shaped data |
| Production | Tenant workloads | Encrypted production data with audited access |

## Release sequence

1. Build immutable images and mobile artifacts from a tagged commit.
2. Verify dependency locks, SBOM, secret scanning and signed artifact provenance.
3. Run unit, integration, tenancy-isolation, migration and end-to-end gates.
4. Back up the database and verify the restore point.
5. Apply backward-compatible database changes.
6. Deploy application workers, queue consumers and scheduler.
7. Run smoke tests and reconciliation checks.
8. Promote gradually; monitor SLOs and rollback signals.

Production secrets belong in the deployment platform's secret manager. They must
never be copied from the supplied legacy archives into source control.

## Rollback

Application rollback uses the previous immutable release. Database changes must
follow expand/migrate/contract: destructive contraction happens only in a later
release after rollback is no longer needed. Failed data migration batches stop,
retain checkpoints and are reversible from verified backups or compensation
commands.
