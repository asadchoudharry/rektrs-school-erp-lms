# Family Engagement, Requests, Consent & Resolution Center acceptance

## Accepted source boundary

The School ERP now has one tenant-safe family-service boundary instead of
treating a delivered message as proof that a guardian was authorized or a
request was resolved.

- Versioned family-engagement policy with independent publication
- Verified, expiring, revocable guardian authority scoped to one learner and
  explicit purposes
- Idempotent requests with server-derived SLA, routing, owner and monotonic
  events
- Collision-safe parent-teacher and support appointments with family
  confirmation evidence
- Versioned, independently approved consent campaigns and exact notice-bound
  grant, decline and withdrawal receipts
- Restricted complaints with independent investigation
- Time-bounded appeals decided by an actor separate from the investigator
- Terminal resolution receipts with family acknowledgement state
- Twelve PostgreSQL forced-RLS tables
- Fourteen governed Laravel/OpenAPI/TypeScript/Flutter operations
- Interactive requests, appointments, consent, complaints/appeals and
  reconciliation workspace

This boundary routes work to documents, finance, transport, attendance,
admissions, wellbeing and other domain services; it does not overwrite those
domains' own authority or ledgers.

## Deterministic acceptance evidence

`tools/data-reconciliation/fixtures/family-engagement-center-sanitized-sample.json`
contains no direct family identifiers or free-text complaint narratives. The
50-row fixture proves:

1. one tenant across every row;
2. no direct identifier or narrative leakage;
3. monotonic policy versions and one current policy;
4. maker-checker policy publication;
5. unique guardian authority identity;
6. child-and-purpose authority scope;
7. authority expiry and revocation truth;
8. idempotent family request identity;
9. monotonic request events and state;
10. server-owned request and complaint SLA;
11. non-overlapping staff appointment slots;
12. exact appointment confirmation;
13. monotonic consent campaign versions;
14. independent consent campaign approval;
15. decision binding to the exact published notice;
16. explicit consent withdrawal state;
17. independent complaint investigation;
18. independent, time-bounded appeal;
19. terminal resolution and acknowledgement evidence; and
20. exact control totals.

The checked-in rehearsal report passes **50 rows and 20/20 controls with zero
blockers**, while deliberately retaining `ready_for_production: false`.

## Security and privacy decisions

- Names, phone numbers, email addresses, addresses, complaint narratives and
  raw identity documents do not belong in the service queue or reconciliation.
- Guardian authority is not household-wide by default.
- A communication delivery receipt does not become a consent or resolution
  receipt.
- Emergency safeguarding disclosures leave this boundary and enter the
  restricted safeguarding workflow.
- Complaint submitter, investigator and appeal reviewer remain independently
  attributable.
- Resolution acknowledgement records acceptance state without preventing a
  valid appeal.

## Runtime gates still required

Live family self-service remains fail-closed until all of the following pass:

- Laravel 13, PostgreSQL forced RLS, Valkey/queue and concurrency execution
- Approved guardian/student relationship import and identity-provider binding
- Revocation, replay, stale-authority, SLA/escalation and appointment-collision
  attacks
- Official email/SMS/WhatsApp/push delivery with consent and quiet-hour policy
- Institution-approved request, complaint, appeal and retention policies
- English, Urdu and Arabic/RTL accessibility testing
- Authenticated guardian, front-office, teacher, complaints-officer and
  institution-owner UAT
- Approved production reconciliation with zero blockers

No source-only sample is evidence that a real guardian has been verified or a
real complaint has been decided.
