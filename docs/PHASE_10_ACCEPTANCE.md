# Phase 10 acceptance — migration, hardening, UAT and release

Status: **In progress — connected source vertical complete; executable acceptance pending**

Date: 12 August 2026

## Accepted in this checkpoint

- A dedicated Production Readiness Center exposes migration rehearsal,
  hardening/SLO, UAT, cutover and rollback controls.
- The release schema is tenant scoped and forces PostgreSQL RLS for migration
  rehearsals, control totals, evidence runs, restore drills, UAT sign-offs,
  release candidates, cutover plans/steps and release decisions.
- Migration rehearsal identities are idempotent and bind source, target,
  mapping, report and rollback-checkpoint checksums.
- A rehearsal is reconciled only when source and target row counts match, all
  declared controls pass and there are zero blocking review items.
- Money and other control totals remain exact integers. No mutable or
  floating-point balance is introduced by release governance.
- Cross-tenant evidence records foreign-tenant access count explicitly; any
  non-zero result blocks the evidence run.
- Restore drills require different execution and verification actors, exact
  control totals, RPO no greater than 15 minutes and RTO no greater than two
  hours.
- Four UAT cohorts are explicit: institution administrator,
  teacher/examination, finance/admissions and student/guardian.
- Release candidates bind source, artifact, SBOM, provenance and evidence
  manifest checksums and expire.
- Release preparation and go/no-go decision require different actors.
- A `go` decision fails closed unless all four UAT cohorts, a restore drill,
  cross-tenant security and executable runtime acceptance have passed.
- Cutover plans bind a pre-cutover checkpoint and rollback plan and constrain
  the read-only window.
- The runbook defines freeze, final backup, delta migration, read-only
  validation, traffic switch, stabilization and automatic rollback triggers.
- OpenAPI, TypeScript and Flutter/Dart clients expose the same seven release
  operations.
- Seven additional staff-only read operations expose readiness totals,
  migration rehearsals, assurance evidence, restore drills, UAT cohorts,
  release candidates and cutover state.
- Student and guardian portal identities cannot enumerate release evidence;
  an active tenant membership and explicit read permission are required.
- Read documents omit source, artifact, report, result, backup, restore, UAT,
  command and rollback checksums, actor hashes and provider/infrastructure
  secret material.
- The connected web workspace authenticates in memory, loads all seven views
  independently and never replaces denied, empty or failed reads with rehearsal
  rows.
- Delivery Truth distinguishes 9/9 source-connected verticals from 0/9
  operationally accepted verticals and seven shared external launch gates.
- A sanitized 48-row fixture passes 15 deterministic controls with zero
  blockers while correctly remaining **not ready for production**.

## Security and release invariants

1. Source-complete evidence is never presented as executable production proof.
2. Direct identifiers, raw credentials and secret values are forbidden from
   sanitized reconciliation fixtures and release evidence.
3. A release decision cannot repair or waive ledger drift, orphaned records,
   tenant-isolation failure or blocking UAT defects.
4. The same actor cannot prepare and approve a release or execute and verify a
   restore drill.
5. Expired evidence fails closed.
6. A live cutover cannot be initiated from the review UI.
7. A client callback, browser interaction or demo status cannot become
   authoritative production evidence.
8. Tenant isolation must pass at the database, HTTP, queue, cache, export,
   object-storage, AI-retrieval and mobile-sync layers.
9. A critical tenant breach, ledger drift or authentication/payment failure is
   an immediate rollback trigger.
10. Rollback proof must return to the checksummed pre-cutover checkpoint without
    losing accepted source writes.

## Runtime gates still required

- Install PHP 8.3+, Composer and the accepted Laravel dependencies.
- Execute all migrations against PostgreSQL and run Pest, PHPStan and Pint.
- Bind Valkey, queues and tenant-isolated object storage.
- Run adversarial RLS and cross-tenant HTTP/job/cache/export/storage/AI/mobile
  journeys.
- Execute all phase APIs and workers against approved provider sandboxes.
- Install supported Flutter/Android/iOS toolchains and complete real-device
  acceptance.
- Import an approved sanitized production database and reconcile every source
  and target control total.
- Execute production-like concurrency, replay, provider failure, queue lag and
  sustained-load tests.
- Complete WCAG 2.2 AA, screen-reader, dynamic-type, English/Urdu/Arabic and RTL
  acceptance.
- Restore a real encrypted backup into an isolated environment and verify RPO,
  RTO and control totals.
- Obtain authenticated UAT sign-off from all four cohorts and operational
  ownership approval.
- Prepare and separately approve the final release candidate, cutover window,
  incident bridge and rollback authority.

Phase 10 and the overall system must not be marked production complete until
these executable gates have immutable evidence.
