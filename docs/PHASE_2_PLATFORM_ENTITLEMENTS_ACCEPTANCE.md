# Phase 2 — Platform entitlements acceptance

Status: **In progress — feature entitlement, quota and release-control source completion slice complete**

## Accepted source boundary

- Plan capabilities and server-owned quota limits publish as immutable,
  checksummed policy versions through maker-checker approval.
- A tenant override is expected-version protected, reason-coded, independently
  approved and expires automatically. It never rewrites the plan policy.
- Usage commands keep only a hashed event identity and source checksum. The
  server derives the quota from the active entitlement, updates the aggregate
  atomically and rejects a replay with different evidence.
- Deterministic rollouts use a stable tenant, feature and pseudonymous subject
  hash. No direct subject identity is stored in the cohort decision.
- An emergency kill switch is a zero-allocation disable, requires separate
  approval, expires, and takes precedence over every rollout.
- Explainable entitlement decisions carry allowed/denied state, a bounded
  reason code, entitlement version and decision checksum.
- Five tenant tables use forced PostgreSQL RLS; the existing entitlement table
  is also upgraded to forced RLS and optimistic versioning.
- Eight governed operations are aligned across Laravel routes, OpenAPI,
  TypeScript and Flutter/Dart clients.
- The deterministic sanitized rehearsal passes **30 rows, 13/13 controls and
  zero blockers** while remaining explicitly not production evidence.

## Runtime gates still required

- Execute the migration on supported PHP, Composer and PostgreSQL and prove
  forced-RLS isolation against HTTP, queue, cache and worker paths.
- Prove concurrent quota consumption, event replay, optimistic override
  conflicts, expiry and rollback under PostgreSQL locking.
- Put the entitlement decision engine in front of every protected HTTP, queue,
  mobile, AI and export operation and prove cache invalidation cannot grant
  stale access.
- Run kill-switch activation and expiry exercises against production-like
  traffic with alerting, incident ownership and rollback evidence.
- Import an approved sanitized Smart School/package entitlement dataset and
  reconcile tenant, policy, override, quota, rollout and decision receipts.
- Obtain authenticated product, security, finance and tenant approvals before
  enabling commercial enforcement.

The interactive Feature Control workspace demonstrates the accepted contract.
It must not be presented as live production enforcement until the runtime gates
above pass.
