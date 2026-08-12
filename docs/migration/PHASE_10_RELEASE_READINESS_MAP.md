# Phase 10 migration and release-readiness map

## Purpose

This map converts the source-complete domain phases into a reversible release
program. It does not migrate a real school database and does not authorize
production traffic.

## Migration waves

| Wave | Source areas | Target truth | Blocking controls |
| --- | --- | --- | --- |
| 1 — Control & identity | Roles, permissions, settings, branches, users | Tenant, institution, campus, membership and entitlement records | Duplicate identity, orphan scope, permission drift, raw credential |
| 2 — Academic & SIS | Sessions, classes, sections, students, guardians | Versioned academic structures, households, students and enrollments | Orphan relation, duplicate student, invalid lifecycle, unmatched count |
| 3 — Financial & operations | Fees, receipts, payroll, library, stock, hostel | Immutable ledgers, custody events and operational histories | Debit/credit drift, negative stock, overlapping allocation, mutable fine |
| 4 — Learning & engagement | Courses, homework, quizzes, live classes, messages | Versioned content, attempts, attendance events and delivery receipts | Duplicate attempt/event, invalid score, missing consent, unsafe artifact |
| 5 — Intelligence & mobile | Reports, AI evidence, devices, sync and push | Versioned metrics, consent, risk review, device trust and release evidence | Direct identifiers in AI, unsafe extension, stale cursor, client-trusted payment |

## Control totals

Each wave records exact source and target integers for:

- row counts;
- relationship counts;
- event counts; and
- money in minor units where the wave contains financial truth.

Any mismatch enters a blocking review queue. The release decision cannot waive
or mutate the mismatch.

## Reversibility

- Every accepted target record keeps a tenant-scoped legacy-record link.
- Every wave has a source checksum, target checksum and pre-wave rollback
  checkpoint checksum.
- Delta imports are idempotent and expected-version aware.
- The legacy system stays authoritative until the separately approved traffic
  switch.
- Rollback restores the pre-cutover checkpoint and replays only explicitly
  accepted post-checkpoint writes.

## Deterministic rehearsal

Command:

```bash
node tools/data-reconciliation/reconcile_release_readiness.mjs \
  tools/data-reconciliation/fixtures/smart-school-release-readiness-sanitized-sample.json \
  docs/migration/phase-10-sample-rehearsal-report.json
```

Current sanitized fixture result:

- 48 evidence rows;
- 15 controls;
- 15 passed;
- zero blockers;
- ready for sanitized rehearsal; and
- **not ready for production**.

## Production evidence boundary

A production `go` decision requires all of the following:

1. approved sanitized production reconciliation with zero blockers;
2. executable Laravel/PostgreSQL/Valkey/queue evidence;
3. zero foreign-tenant access across every adversarial surface;
4. passed production-like performance, accessibility and provider resilience;
5. passed isolated backup restore within RPO/RTO;
6. authenticated sign-off from all four UAT cohorts;
7. current checksummed release candidate and cutover plan; and
8. separate preparation, verification and decision actors.
