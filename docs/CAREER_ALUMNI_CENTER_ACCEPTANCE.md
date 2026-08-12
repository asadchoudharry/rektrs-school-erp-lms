# Learner Portfolio, Career, Alumni & Placement Center acceptance

Status: **Source complete; runtime acceptance pending**.

## Accepted source evidence

- Versioned portfolio, opportunity and alumni policy with separate publication approval.
- Private, learner-scoped portfolios with monotonic versions and verified evidence items.
- Consent-bound, field-limited portfolio publication receipts with explicit expiry.
- Provider-verified opportunities with checksummed eligibility and fairness review.
- Separate opportunity approval and one application per learner/opportunity.
- Strictly monotonic application decisions with checksummed reviewer evidence.
- Placement outcomes linked to selected applications and verified providers.
- Graduation-evidenced learner-to-alumni transition with expiring contact consent.
- Safeguarding-, consent-, purpose- and expiry-bound alumni mentorships.
- Purpose-limited alumni engagements without direct contact identifiers.
- 13 tenant-owned tables with PostgreSQL forced RLS.
- 15 governed Laravel API operations plus TypeScript and Flutter/Dart clients.
- Responsive learner-success workspace covering portfolios, opportunities,
  applications, placements, alumni, mentorship and assurance.
- Deterministic 56 evidence-row reconciliation with **22/22 controls**, zero
  blockers and `ready_for_production: false`.

## Decision boundaries

- Portfolio ownership does not grant publication authority.
- Opportunity matching remains advisory; it cannot automatically accept,
  reject, rank or place a learner.
- A placement is not valid because a client or learner reports it. The selected
  application, provider evidence and verification receipt must agree.
- Graduation does not silently expose historic learner contact data. Alumni
  outreach requires a new purpose-limited consent receipt.
- Mentorship never exposes direct contact channels and must expire.

## Runtime gates still required

- Execute Laravel migrations, Pest journeys, PostgreSQL forced-RLS and
  adversarial cross-tenant tests.
- Import approved Smart School alumni, education, skills and work-experience
  records through the published migration map.
- Bind approved employer/alumni identity, opportunity and communication
  providers through secret references.
- Run concurrent portfolio versioning, duplicate application, decision
  sequencing, placement verification, consent withdrawal and mentorship expiry
  tests.
- Obtain authenticated learner/guardian, career counselor, placement officer,
  alumni officer, privacy and institutional-owner UAT.

No illustrative record in the Sites interface is connected production data.
