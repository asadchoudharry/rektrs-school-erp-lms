# Student Wellbeing Center migration map

| Legacy / source evidence | Target boundary | Migration decision |
| --- | --- | --- |
| Behaviour Records add-on categories and incidents | `wellbeing_behaviour_incidents` | Map stable category codes and bounded integer points; hash learner, reporter and reviewer references |
| Behaviour parent acknowledgements | `wellbeing_behaviour_incidents.guardian_ack_status` | Migrate state only after consent and delivery evidence review |
| Student medical flags and documents | `wellbeing_medical_profiles` | Do not copy diagnosis or narrative fields into shared evidence; retain approved profile and emergency-protocol checksums |
| Front-office infirmary / incident records | `wellbeing_clinic_encounters` | Publish allowlisted symptom/action/disposition codes; require consent or emergency override |
| Guardian permissions and custody evidence | `wellbeing_consent_receipts` | Create purpose-specific receipts with effective, expiry and revocation state |
| Complaints, welfare and safeguarding notes | `wellbeing_safeguarding_cases` | Quarantine raw narrative; create pseudonymous case identity, risk, owner and summary checksum |
| Safeguarding history | `wellbeing_safeguarding_events` | Rebuild an ordered immutable timeline; unresolved gaps are blocking |
| Pastoral / behavior improvement plans | `wellbeing_intervention_plans` | Bind every plan to a clinic, safeguarding or behaviour source and require separate approval |
| Follow-up notes | `wellbeing_intervention_reviews` | Convert approved reviews into monotonic outcome receipts; quarantine unverifiable free text |
| Case sharing / exports | `wellbeing_disclosure_receipts` | Create purpose, role, field-set, policy and expiry receipts; do not migrate standing access |
| Legacy activity logs | `wellbeing_audit_receipts` | Retain only allowlisted event codes, aggregate IDs, actor hashes and evidence checksums |

## Rehearsal order

1. Publish the reviewed wellbeing policy and role/access matrix.
2. Import stable behavior categories and consent-purpose codes through signed
   templates.
3. Hash learner, guardian, reporter, clinician, owner and approver references.
4. Quarantine raw clinical and safeguarding narrative for restricted review.
5. Import current medical-profile and guardian-consent evidence.
6. Import clinic encounters, behaviour incidents and safeguarding cases.
7. Reconstruct every safeguarding transition in strict sequence.
8. Link intervention plans and reviews to valid source records.
9. Generate purpose-limited disclosure and audit receipts.
10. Reconcile every count, relationship, actor separation, expiry and control
    total before any role can use migrated evidence.

## Rejections that remain blocking

- raw passwords, credentials, provider tokens or secret values;
- names, email addresses, phone numbers, CNIC/passport values or direct learner
  identifiers in the governed fixture;
- plaintext diagnoses, medical notes, safeguarding narratives or disciplinary
  descriptions outside approved restricted storage;
- clinic encounters without active consent or emergency-protocol evidence;
- skipped or reordered safeguarding transitions;
- safeguarding closure by the case opener;
- serious behaviour incidents without an independent reviewer;
- intervention plans with orphan source records or self-approval;
- disclosures without a published-policy checksum or beyond 24 hours;
- any foreign-tenant row, orphan audit receipt or reconciliation drift.

The sample report is ready for sanitized rehearsal only. It must never set
`ready_for_production: true` until PostgreSQL RLS, approved data, clinical and
safeguarding governance, workers, concurrency, retention, UAT and authorized
cutover have all passed.
