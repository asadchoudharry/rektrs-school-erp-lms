# Unified Workflow, Approvals & Task Inbox acceptance

Date: 30 July 2026

## Accepted source boundary

- Eight tenant-owned tables preserve versioned workflow definitions, source
  tasks, assignments, decisions, bounded delegations, monotonic escalations,
  reconciliations and immutable audit receipts.
- PostgreSQL policies enable and force tenant RLS for every workflow table.
- Definitions are immutable versions. A pending definition activates only
  after approval by a different authorized actor; the former active version is
  superseded, never overwritten.
- Source tasks are replay-safe and pseudonymous. The domain, source type,
  source reference hash and evidence checksum must be unique and match an
  active same-domain definition.
- Decisions use expected versions, reject stale writes and prohibit requesters
  from approving their own task.
- Delegations are task-scoped, time-bounded, separately approved and cannot
  outlive the task SLA.
- Escalation state is derived by the server after SLA expiry and advances only
  one level at a time.
- Approval never performs the business action. Completion requires the exact
  approved decision receipt and a separate execution actor.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart expose the same nine
  governed operations, including the read-only inbox.
- The interactive Workflow Center covers the approval inbox, task inspection,
  approve/return decisions, delegation, SLA escalation, definition versioning
  and reconciliation.

## Deterministic rehearsal

The sanitized fixture contains **34 evidence rows** and passes **16/16
controls** with zero blockers. It contains no direct learner, guardian,
employee or approver identity and always reports `ready_for_production: false`.

## Runtime gates still required

1. Execute the migration and all transitions on PostgreSQL with forced-RLS,
   cross-tenant HTTP/job/cache/export attacks and authenticated policy tests.
2. Prove optimistic locking, duplicate delivery, quorum, delegation,
   escalation and completion behavior under concurrent workers.
3. Bind Valkey queues, notification providers, quiet-hours/preferences,
   retry/dead-letter handling and source-module completion adapters.
4. Import approved sanitized Smart School workflow sources and reconcile every
   open approval, decision, assignment, SLA and terminal outcome.
5. Complete authenticated UAT for institution owners, administrators,
   academic, finance, HR and operational approvers.

This source checkpoint must not be presented as an executed production
workflow service or as approval to perform live school actions.
