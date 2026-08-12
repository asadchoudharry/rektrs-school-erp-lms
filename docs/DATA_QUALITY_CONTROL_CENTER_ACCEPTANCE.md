# Data Quality, Reconciliation & Exception Control Center acceptance

Date: 30 July 2026

## Source boundary completed

- Ten tenant-owned PostgreSQL tables preserve versioned data contracts,
  executable rules, checksum-bound profiling runs, balanced rule results,
  steward-owned exceptions, duplicate clusters, remediation plans/actions,
  reconciliation evidence and immutable audit receipts.
- Every table enables and forces tenant row-level security using the
  request-scoped `app.tenant_id`.
- Contract versions are monotonic, schema/mapping checksum bound and published
  only by a different authorized actor.
- Rule codes are immutable inside a published contract. Profiling cannot start
  until the complete active-rule count matches the contract.
- Rule results require `evaluated = passed + failed` and cannot exceed the
  frozen source snapshot.
- Exceptions keep pseudonymous record references and exact evidence; duplicate
  records are never merged silently.
- Remediation plans require impact preview, a separate approver, an expiring
  execution window, a rollback checkpoint and strictly monotonic receipts.
- Twelve governed APIs have TypeScript and Flutter/Dart client parity.

## Interactive review surface

The Data Quality Center covers:

- institution-wide quality score and dataset lineage;
- versioned contracts and immutable rule catalogue;
- steward assignment and evidence-bound exception dispositions;
- duplicate-cluster survivor approval;
- impact preview, maker-checker remediation and bounded execution;
- exact cross-module reconciliation with a visible production lock.

## Deterministic rehearsal

The sanitized fixture contains **48 evidence rows** across contracts, rules,
runs, results, exceptions, duplicate clusters, remediation plans/actions,
reconciliation and audit receipts.

The rehearsal passes **20/20 controls with zero blockers** and explicitly
retains `ready_for_production: false`.

## Runtime gates still required

1. Execute the migration and all twelve APIs on Laravel 13, PostgreSQL and
   Valkey with forced-RLS and adversarial cross-tenant tests.
2. Import only an approved sanitized Smart School production rehearsal and
   prove source snapshots, schema mappings and every control total.
3. Bind real profiling and correction workers; prove replay, crash-resume,
   concurrency, stale-write and rollback behavior.
4. Reconcile student, guardian, enrollment, result, receipt and money totals
   with data-owner and finance-owner sign-off.
5. Prove that duplicate merges preserve historical references and that no
   dashboard action can mutate source records directly.
6. Obtain authenticated data-steward, academic-owner, finance-owner, privacy
   and release approvals before any live correction.

This checkpoint must not be presented as production data cleansing,
production reconciliation or authorization to alter live school records.
