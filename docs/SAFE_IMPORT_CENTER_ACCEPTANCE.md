# Safe Import & Migration Control Center acceptance

Last updated: 30 July 2026.

## Source-complete boundary

The governed Import Center now provides:

- versioned templates with required columns, foreign-key rules and immutable
  schema signatures;
- maker-checker template and batch approval;
- duplicate source detection using a tenant-scoped file fingerprint;
- dry-run validation for schema, row, duplicate, orphan, relationship and money
  controls;
- a checksum-bound error workbook contract;
- monotonic, idempotent and resumable chunk checkpoints;
- exact source = target + rejected row controls;
- a reversible legacy-ID ledger boundary;
- dual-controlled rollback receipts;
- exact reconciliation of rows, relationships, money and rollback checkpoints;
- forced tenant RLS across all eight Import Center evidence tables;
- OpenAPI plus typed TypeScript and Flutter/Dart clients; and
- an interactive Import Center workspace.

The sanitized rehearsal passes **40 source rows, 16/16 controls and zero
blockers**. It deliberately remains `ready_for_production: false`.

## Security and integrity invariants

1. A template key/version cannot be replayed with a different schema signature.
2. A source fingerprint cannot be reused with different content or mapping.
3. Validation totals must equal the batch source row count.
4. The validation schema signature must match the approved template.
5. A batch with any blocker cannot be approved.
6. The batch requester cannot approve their own batch.
7. Chunk ordinals are contiguous and replay-safe.
8. Every chunk proves `source = target + rejected`.
9. Reconciliation must match the batch and committed chunk ledger.
10. Rollback execution and verification require different actors and exact
    control totals.

## Runtime gates still required

This source checkpoint must not be presented as a completed production import.
Production acceptance still requires:

- PHP 8.3+, Composer, Laravel 13, PostgreSQL and Valkey execution;
- real forced-RLS and adversarial cross-tenant tests;
- tenant-isolated upload quarantine, object storage and malware scanning;
- XLSX/CSV streaming parsers and checksum-bound error workbook rendering;
- concurrent workers, retries, interruption/resume and idempotency tests;
- an approved sanitized Smart School database;
- exact identity, relationship, money and document reconciliation;
- encrypted backup and isolated restore before the first production rehearsal;
- authenticated data-owner, finance, privacy and operations approval; and
- separately authorized live cutover and rollback authority.
