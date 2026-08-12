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
