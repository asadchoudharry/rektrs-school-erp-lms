# Phase 2 — Tenant data lifecycle and privacy operations acceptance

Status: **In progress — tenant data lifecycle source completion slice complete**

## Accepted source boundary

- Tenant retention policies are versioned, regional and maker-checker. Dataset
  rules use an allowlist and remain between 1 and 3,650 days; clients cannot
  silently replace an active version.
- Legal holds keep only hashed record references. An active hold overrides
  ordinary retention, data-subject erasure and tenant offboarding. Placement
  and release require different actors and immutable evidence checksums.
- Data-subject access, correction, erasure, portability and restriction
  requests retain a pseudonymous subject reference, jurisdiction, verification
  evidence and due date without storing direct contact identity.
- Exports are purpose-limited, dataset-scoped, separately approved and expire
  within 72 hours. Approval means `approved_for_generation`; it never claims a
  worker generated an artifact.
- Tenant offboarding starts with a reversible suspension request. An approved
  retention version, exact inventory, final export, rollback plan, zero active
  legal holds and a separate actor are mandatory before
  `approved_for_suspension`.
- Source approval never claims termination or deletion. A runtime worker must
  move an offboarding request into `destruction_in_progress` before a provider
  receipt can be verified.
- Destruction evidence compares expected and destroyed encryption-key, object
  and database-record totals. Executor and verifier must differ, and a trusted
  provider attestation plus control-total checksum remain mandatory.
- Eight lifecycle tables use forced PostgreSQL RLS. Laravel routes, OpenAPI,
  TypeScript and Flutter/Dart expose the same eleven governed operations.
- The deterministic sanitized rehearsal passes **32 rows, 16/16 controls and
  zero blockers** while explicitly remaining non-production evidence.

## Runtime gates still required

- Execute the migration in PHP/Composer/PostgreSQL and prove forced RLS across
  policy, hold, request, export, offboarding, destruction, audit and
  reconciliation paths.
- Bind approved regional database/object-storage/KMS providers and verify that
  residency routing cannot fall back to an unapproved region.
- Execute export workers with tenant-isolated objects, purpose authorization,
  checksum/MIME/size receipts, expiry and verified physical deletion.
- Obtain jurisdiction-specific privacy/legal review for retention ranges,
  statutory exceptions, minor-data safeguards and data-subject due dates.
- Execute legal-hold placement/release, erasure exclusion and offboarding
  concurrency attacks with no foreign-tenant or premature deletion.
- Run a real tenant suspension, restore/rollback and separately authorized
  destruction rehearsal against approved sanitized data.
- Verify KMS key destruction, object deletion, database purge and retained audit
  exclusions through trusted provider attestations and independent totals.
- Reconcile approved production lifecycle data and obtain authenticated privacy,
  security, tenant-owner and operations approvals.

The interactive Data Lifecycle workspace demonstrates the accepted contract. It
must not be presented as live export, suspension, termination or deletion until
these runtime gates pass.
