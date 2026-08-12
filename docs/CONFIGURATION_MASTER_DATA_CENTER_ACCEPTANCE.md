# Configuration, Master Data & Numbering Control Center acceptance

Last updated: 30 July 2026.

## Accepted source boundary

- Ten forced-RLS PostgreSQL tables separate configuration sets, immutable
  versions, scoped overrides, reference catalogs and values, number sequences
  and allocations, short-lived drift receipts, reconciliation and audit
  receipts.
- Configuration payloads are schema-bound, checksummed and explicitly reject
  password, token, API-key, credential and secret-bearing keys.
- Versions advance monotonically, require exact impact evidence, a different
  authorized approver and an explicit publication receipt. One configuration
  version can be published per set; earlier versions remain immutable.
- Effective values resolve through deterministic tenant, institution, campus,
  academic-session and role scope without silent mutation.
- Reference-data codes remain stable, localized in English, Urdu and Arabic,
  effective-dated and readable after retirement.
- Human-readable admission, staff, invoice, receipt and accession identifiers
  use database row locks, expected versions, unique allocation identities and
  never reuse an issued number.
- Runtime drift compares expected and observed checksums, expires within
  30 minutes and quarantines mismatched workers. Runtime values never promote
  themselves into approved source truth.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart clients expose ten
  governed operations with tenant context.
- The visible Configuration Center covers version promotion, master data,
  atomic numbering, drift control and exact reconciliation.

## Deterministic rehearsal

The sanitized fixture contains **46 evidence rows** across configuration sets,
versions, overrides, reference data, number sequences and allocations, drift
receipts, reconciliation and audit receipts.

The deterministic report passes **18/18 controls** with zero blockers:

1. Tenant and forced-RLS scope.
2. No secret-bearing configuration.
3. Configuration-set identity.
4. Schema-bound versions.
5. Monotonic version history.
6. Impact evidence before approval.
7. Maker-checker publication.
8. One published version per set.
9. Deterministic scope inheritance.
10. Stable reference codes.
11. Localized reference integrity.
12. Effective-date integrity.
13. Sequence-key identity.
14. Atomic monotonic allocation.
15. No allocated-number reuse.
16. Expiring drift evidence.
17. Audit-receipt linkage.
18. Exact control totals.

The report remains `ready_for_production: false`.

## Runtime gates still required

- Execute the migration and services on supported PHP, Laravel and PostgreSQL.
- Prove forced RLS under HTTP, job, cache and export cross-tenant attacks.
- Run concurrent allocation, replay, crash-resume, period-reset and collision
  tests using real PostgreSQL row locking.
- Bind Valkey/cache and worker invalidation, then prove effective-value
  propagation without stale or mixed-version reads.
- Import only approved Smart School settings and reference values; remove raw
  credentials and reconcile every mapped setting, code and numbering series.
- Exercise real document, finance, admission, mobile and integration consumers
  against staged and published versions.
- Obtain authenticated institution-owner, finance, academic, privacy,
  operations and UAT approval.

This checkpoint must not be presented as live configuration promotion or
production numbering. Every runtime mutation remains fail-closed until the
above evidence passes.
