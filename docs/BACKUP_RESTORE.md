# Backup and restore

## Policy

- Encrypted PostgreSQL base backups plus point-in-time recovery logs.
- Versioned object-storage backups with lifecycle protection.
- Encryption keys stored separately from backup media.
- Daily automated verification and quarterly full restore drills.
- Retention is configured per legal and tenant contract requirements.

## Restore drill

1. Select a recovery point and record its checksum and provenance.
2. Restore into an isolated environment with outbound integrations disabled.
3. Apply only the application version compatible with that schema.
4. Validate migrations, tenant counts, financial totals, attendance totals,
   object references and orphan checks.
5. Run representative tenant-isolation and API smoke tests.
6. Record achieved recovery point/time and destroy the drill environment
   according to the data-retention policy.

Production restoration requires incident-command approval and a written cutover
plan. A backup is not considered valid until a restore drill succeeds.

## Local empty-tenant recovery regression

Install the Laravel development dependencies and PostgreSQL client/server binaries.
Run as an unprivileged operating-system user (PostgreSQL refuses root):

```bash
PG_BIN=/usr/lib/postgresql/17/bin REKTRS_SYNTHETIC_RECOVERY=yes   node scripts/acceptance/empty-tenant-recovery.mjs /tmp/new-empty-recovery-report.json
```

`PG_BIN` can be omitted when the server utilities are on PATH. `PHP_BINARY` may
select a local PHP executable. The report path and its `.sha256` sidecar must
not exist. No external database URL, backup path or production credentials are
accepted. Inherited database options are cleared; DB_URL is explicitly empty.
The runner creates a random-port, SCRAM-authenticated loopback-only cluster,
uses a separate test database, migrates and provisions synthetic schools,
activates one through native owner/setup actions, dumps and restores the
whole synthetic database, independently reboots Laravel against the restored
copy and verifies row fingerprints, exact RLS inventory, isolation and replay.
Both tenants remain empty of learner/family/enrollment/import rows. Ephemeral
cluster and generated test configuration are removed before evidence is saved.

This database regression is additional local evidence. The signed G06 pilot
gate, canonical container runtime, live volume/object/PITR restoration and
production incident authority retain their existing contracts.

## Regional-server clock and container capability checks

The local recovery regression deliberately runs PostgreSQL with server timezone
Asia/Karachi while Laravel's connection timezone is explicitly UTC. It also runs
the onboarding/MFA/Day-One HTTP feature tests in a separate disposable database,
including proof that fresh tokens work and expired tokens remain rejected.

`node scripts/acceptance/docker-capability.mjs` is a read-only local probe. Exit
0 means an actual local daemon answered; exit 2 records a precise environment
blockage. It never starts/installs Docker, changes context, or contacts explicit
or remote endpoints. Docker CLI absence and canonical runtime exit 127 are
recorded in `acceptance/empty-tenant-recovery-420.json`; they are not a passed
container gate.

## Canonical native backend

`bash scripts/runtime-acceptance.sh` automatically selects the native backend
when Docker is absent. Set `RUNTIME_BACKEND=native` to select it explicitly,
with PHP, Composer development dependencies, PostgreSQL server/client tools,
Valkey server/CLI and both frontend dependency sets installed. No paid services.
Use a fresh `RUNTIME_EVIDENCE_DIR`; it is verified before the gate returns.
The normal evidence verifier accepts this explicit local-only native contract.

The empty-tenant profile executes full source/lint with the reviewed exact
hash-bound exclusions in `scripts/acceptance/empty-recovery-exclusions.json`.
New or changed failures are rejected. This is scoped local acceptance, with
actual native service and executable evidence, not fabricated container evidence
or production promotion. Docker mode keeps the existing container contract.
