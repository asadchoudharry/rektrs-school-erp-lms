# Phase 7B acceptance — family, safety and wellbeing

Status: **In progress — source-connected role views remain incomplete at the full acceptance layer, while the checkpoint-63 wellbeing policy/clinic slice now passes the repository Laravel/PostgreSQL/Valkey gate**.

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

## Checkpoint-63 wellbeing runtime evidence

- Policy acknowledgement, clinic encounter and protected wellbeing transitions
  now retain executable tenant-scoped authorization, replay and evidence
  coverage against PostgreSQL/Valkey.
- The merged wellbeing hardening slice passed Source Quality and Platform
  Runtime; this does not establish clinical-provider, approved-roster,
  safeguarding disclosure or authenticated guardian/student/staff UAT.

## Runtime acceptance still required

- Extend the passing wellbeing repository runtime through the broader family/safety journeys, forced-RLS attacks and authenticated role/browser acceptance.
- Bind approved identity, emergency notification, clinical referral and device
  providers plus official campus rosters and guardian relationships.
- Complete evidence-heavy consent, accountability, reunification, clinic,
  intervention and restricted-disclosure forms.
- Reconcile approved Smart School/institution data and complete authenticated
  guardian, student, teacher, safety, clinical and safeguarding UAT.
