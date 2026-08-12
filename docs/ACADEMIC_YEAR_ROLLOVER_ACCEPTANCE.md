# Academic Year Close, Promotion & Rollover acceptance

Last updated: 30 July 2026.

## Accepted source boundary

The source now defines one tenant-safe, reversible boundary for closing an
academic session and opening the next one.

Accepted controls:

- A versioned plan binds distinct source/target sessions, exact learner and
  section totals, target structure and a pre-rollover recovery checkpoint.
- Readiness fails closed until result locks, finance, attendance corrections,
  target structures and all control totals pass.
- Every learner receives exactly one pseudonymous, sequenced promotion,
  retention, graduation, transfer or withdrawal decision.
- Fee arrears are carried forward in integer minor units through a balanced
  debit/credit control.
- A different authorized actor approves the complete decision set.
- Execution uses monotonic, idempotent, resumable chunks with source/target
  checksums and a chained prior checkpoint.
- Final reconciliation requires exact learner rows, decision classifications,
  balances, target capacity and operational continuity with zero blockers.
- Completion binds the exact passed reconciliation; rollback binds the original
  checkpoint, exact restored count and a different verifier.
- All eight evidence tables use PostgreSQL forced tenant RLS.
- Laravel routes, OpenAPI and TypeScript/Dart clients expose eight governed
  operations.
- The interactive workspace covers readiness, learner decisions, bounded
  execution, reconciliation, final close and rollback authority.
- The sanitized rehearsal contains 19 evidence rows and passes 18/18 controls
  with zero blockers.

## Runtime gates still required

- Execute migrations and journeys with PHP 8.3+, Composer, Laravel 13,
  PostgreSQL, Valkey and real queue workers.
- Load an approved sanitized Smart School database and reconcile the complete
  session, student, result, fee, timetable, transport and hostel population.
- Execute duplicate request, chunk concurrency, crash/resume, stale plan,
  cross-tenant, RLS and rollback-race attacks.
- Bind production report/receipt workers, object storage and notification
  providers to the new-session activation flow.
- Complete authenticated academic, examination, finance, operations and school
  owner approvals.

This checkpoint is source and sanitized-rehearsal evidence. It must not be
presented as an executed school-year rollover.
