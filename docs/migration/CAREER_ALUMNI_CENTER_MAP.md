# Career and alumni migration map

| Legacy evidence | Governed target | Required treatment |
| --- | --- | --- |
| `student_education` and Student CV education rows | `portfolio_evidence_items` | Link to a pseudonymous learner portfolio; verify source and artifact checksums |
| `student_skill` | `learner_portfolios` / evidence items | Normalize an approved skill taxonomy; never copy free-text endorsements as verified evidence |
| `student_work_experience` | `portfolio_evidence_items` / `career_placements` | Quarantine narrative; verify provider and outcome evidence before placement classification |
| Alumni student conversion | `alumni_profiles` | Require final graduation evidence and a new expiring alumni contact-consent receipt |
| Alumni events | `alumni_engagements` | Preserve purpose, schedule, consent and outcome checksums without direct contact data |
| Certificates, results, projects and awards | `portfolio_evidence_items` | Resolve only approved source records and retain immutable checksum linkage |
| External jobs, internships and scholarships | `career_opportunities` | Verify provider, eligibility, dates and fairness evidence; require separate approval |
| Applications and decisions | `career_applications` / events | Generate one deterministic application identity and rebuild a monotonic decision timeline |
| Successful outcomes | `career_placements` | Link one selected application to one verified provider outcome |
| Alumni mentoring records | `alumni_mentorship_matches` | Require alumni and learner consent, safeguarding evidence, purpose and expiry |
| Legacy activity logs | `career_audit_receipts` | Keep only allowlisted event codes, aggregate IDs, actor hashes and checksums |

## Rehearsal order

1. Freeze and checksum the approved source snapshot.
2. Publish the career/alumni policy with a separate approver.
3. Create private learner portfolios and attach only resolvable evidence.
4. Review every unverified education, skill, project and work-history row.
5. Publish portfolios only after consent, evidence and field-set review.
6. Verify providers and publish fair-access opportunities.
7. Rebuild one application identity and one monotonic decision timeline.
8. Verify placement outcomes against selected applications.
9. Transition eligible graduates using final academic evidence and new alumni consent.
10. Import purpose-limited alumni engagement and mentorship evidence.
11. Run the exact 22-control reconciliation and resolve every blocker.

Do not infer a placement from work-history text, an alumni identity from an old
status flag, or current contact consent from historic communication activity.
The sample report must never be changed to `ready_for_production: true`; only an
approved runtime rehearsal and authenticated sign-off can authorize promotion.
