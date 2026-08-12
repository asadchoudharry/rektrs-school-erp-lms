# Phase 7B acceptance — family, safety and wellbeing

Status: **In progress — source-connected role views are implemented and executable runtime acceptance is pending**.

## Source-complete evidence

- Seven authenticated reads cover the cross-domain overview, family services,
  consent, campus readiness, incident command, learner support and restricted
  safeguarding workflow state.
- Institution and campus contexts are mandatory for every document.
- Student and guardian portal identities are restricted to linked learners with
  an active enrollment in the selected campus.
- Restricted safeguarding casework always denies portal identities and requires
  the dedicated safeguarding permission.
- Read documents omit direct identities, contact destinations, actor hashes,
  evidence checksums, clinical notes and safeguarding narratives.
- Family request, appointment, campus incident and safeguarding transitions use
  governed write endpoints and reload server truth after success.
- The web runtime keeps credentials and tokens in memory only and loads each
  authorized view independently without falling back to rehearsal records.
- OpenAPI, TypeScript and Flutter contracts cover all seven reads and four
  connected command journeys.

## Runtime acceptance still required

- Execute Laravel/PHP, PostgreSQL forced-RLS and Valkey/queue journeys.
- Bind approved identity, emergency notification, clinical referral and device
  providers plus official campus rosters and guardian relationships.
- Complete evidence-heavy consent, accountability, reunification, clinic,
  intervention and restricted-disclosure forms.
- Reconcile approved Smart School/institution data and complete authenticated
  guardian, student, teacher, safety, clinical and safeguarding UAT.
