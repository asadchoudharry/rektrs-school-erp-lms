# Production cutover and rollback runbook

## Fresh SaaS initial launch (current scope)

Launch a new SaaS with empty learner/family/enrollment records. Do not stop a
legacy system, import a delta, or route rollback traffic to an old school app.
Use normal schema migrations, the platform owner bootstrap and fresh school
provisioning. Verify tenant isolation, empty startup, independent activation,
then newly created native records and authenticated role journeys. Require
provider/device, security/performance/accessibility and isolated restore proof
before the independent production go/no-go. Roll back to the previous approved
SaaS artifact/configuration; preserve new school data and its backup evidence.

The migration-specific sequence below is historical guidance only and is not
a prerequisite for this fresh app. It applies only to a separately explicit
future legacy migration request. `docs/FRESH_SAAS_SETUP.md` owns current setup.

## Authority

This runbook is executable only after the Phase 10 acceptance gates are
complete. Source readiness, a demo click or a deployment checkpoint is not
authorization to migrate production data or switch traffic.

Required roles:

- release commander;
- migration operator;
- database/restore verifier;
- security observer;
- school operations owner;
- communications owner; and
- independent go/no-go approver.

No person may prepare and approve the same release or execute and verify the
same restore drill.

## Pre-cutover

### T−7 days

- Freeze target schema and migration mappings.
- Run approved sanitized production reconciliation.
- Close every blocking duplicate, orphan, balance, grade, custody and event
  review item.
- Complete RLS, security, performance, accessibility, provider and device
  evidence.
- Complete all four UAT cohort sign-offs.
- Verify incident bridge, contact tree and rollback authority.

### T−24 hours

- Freeze configuration and non-essential administrative changes.
- Record source, artifact, SBOM, provenance and evidence-manifest checksums.
- Confirm evidence has not expired.
- Confirm backup capacity, object-storage isolation and restore environment.
- Publish the user communication window without exposing credentials or
  sensitive topology.

### T−2 hours

- Create and verify the final encrypted backup.
- Record the pre-cutover checkpoint checksum.
- Validate restore metadata and encryption-key availability.
- Record source ledger and relationship control totals.
- Enter the approved read-only window.

## Cutover

1. Stop legacy writes and prove the write lock.
2. Capture the final source sequence/checksum.
3. Import the idempotent delta.
4. Run every row, relationship, event and money control total.
5. Run cross-tenant, authentication, admission, attendance, fee, grade,
   communication and mobile smoke tests in read-only mode.
6. Verify queues, webhooks, storage and observability.
7. Independent approver records `go` or `no_go`.
8. On `go`, switch traffic and open only allowlisted write paths.
9. Observe the stabilization window for at least 30 minutes.

## Immediate rollback triggers

- any unauthorized foreign-tenant read or write;
- any debit/credit or immutable-ledger control-total drift;
- any critical authentication, authorization or payment-truth failure;
- loss of the final backup or rollback checkpoint;
- non-idempotent duplicate writes; or
- corruption of learner, grade, attendance, custody or device truth.

Decision-bridge triggers:

- p95 latency above two seconds for ten consecutive minutes;
- queue lag above fifteen minutes;
- sustained provider failure beyond the approved degraded mode;
- error-budget burn above the emergency threshold; or
- accessibility or critical journey regression affecting a role cohort.

## Rollback

1. Disable target writes and keep an immutable incident timeline.
2. Restore routing to the legacy system.
3. Restore the pre-cutover checkpoint if target state was mutated.
4. Reconcile accepted post-checkpoint writes from the bounded handoff ledger.
5. Re-run tenant isolation and all control totals.
6. Record rollback reason, evidence checksums, affected windows and owners.
7. Communicate service restoration and next decision time.
8. Do not reuse the failed release candidate; prepare a new immutable version.

## Exit criteria

Cutover is complete only when:

- stabilization SLOs hold;
- queues and providers are healthy;
- cross-tenant checks remain zero;
- all control totals still match;
- no critical UAT journey has regressed;
- backup/restore evidence remains current; and
- the release commander and school operations owner close the incident bridge.

