# Student Wellbeing, Safeguarding & Behaviour Center acceptance

Status: **Source completion slice complete**

Date: 30 July 2026

## Accepted in this checkpoint

- A dedicated school-level Student Care workspace replaces the former generic
  Health, Behaviour & Safeguarding module card.
- Versioned wellbeing policy, consent, clinical, safeguarding, behaviour,
  intervention, disclosure, reconciliation and audit evidence share one
  tenant-safe boundary.
- Twelve tables force PostgreSQL row-level security using the request tenant
  context.
- Medical profiles store pseudonymous learner references and checksums rather
  than diagnosis text, direct identifiers or unrestricted notes.
- Clinic encounters require active purpose-specific guardian consent or a
  checksum-bound emergency protocol override.
- Safeguarding cases use a strict open → triaged → referred/monitoring → closed
  state machine with monotonic events and a different closure actor.
- High and critical safeguarding cases automatically retain a legal/safety hold
  signal.
- Behaviour evidence supports positive and corrective points while bounding
  points to integer values from -100 to 100.
- Medium, high and critical behaviour incidents require a different reviewer
  from the reporter.
- Intervention plans bind an originating clinic encounter, safeguarding case or
  behaviour incident; approval requires unexpired evidence and a different
  actor.
- Intervention reviews are strictly monotonic and a completed plan requires a
  completed review receipt.
- Restricted disclosures bind purpose, recipient role, exact field-set
  checksum, published policy checksum, actor and an expiry no greater than 24
  hours.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart expose the same fourteen
  governed operations.
- A sanitized 44-row fixture passes 19/19 deterministic controls with zero
  blockers while explicitly remaining not ready for production.

## Security and safeguarding invariants

1. No direct learner, guardian, reporter, clinician or case-owner identity is
   stored in the governed evidence tables.
2. Clinical notes, diagnoses and safeguarding narratives remain outside shared
   operational views; only checksums and allowlisted codes cross the boundary.
3. Guardian consent cannot be inferred from enrollment or prior use.
4. Emergency clinical access requires a published protocol checksum and an
   immutable receipt.
5. A safeguarding case cannot skip, reorder or overwrite a transition.
6. The case opener cannot approve final closure.
7. Behaviour points never become an unreviewed permanent learner label.
8. Serious behaviour incidents require reporter/reviewer separation.
9. An intervention cannot exist without a governed source record.
10. Disclosure receipts never authorize indefinite access or raw narrative
    export.
11. Audit receipts must resolve to a governed wellbeing aggregate.
12. A client click or demo state cannot become production clinical,
    safeguarding or disciplinary evidence.

## Runtime gates still required

- Execute the migration against PostgreSQL and prove forced RLS under HTTP,
  queue, export and worker attacks.
- Obtain clinical-governance, safeguarding-lead, legal/privacy and retention
  review for every active jurisdiction.
- Import an approved sanitized Smart School and Behaviour Records rehearsal
  dataset through the governed import boundary.
- Reconcile legacy behaviour categories, point rules, medical flags, guardian
  acknowledgements and intervention histories.
- Bind approved notification and statutory-referral adapters through secret
  references and purpose-limited disclosure rules.
- Run concurrent encounter, incident, case-transition, consent-revocation and
  intervention-review journeys.
- Verify restricted-field rendering, print/export suppression and expiry in
  real object storage and document workers.
- Complete authenticated nurse/doctor, counselor, safeguarding officer,
  principal, teacher and guardian UAT.

This checkpoint must not be presented as medical advice, safeguarding
authority approval, connected production data or executable case management
until all runtime gates have immutable evidence.
