# Authorized add-on compatibility and activation map

## Rule

Preserve licensed capability evidence; do not copy legacy runtime ownership.
The rebuilt bounded context, ledger, identity, configuration and document
snapshot remain authoritative.

| Authorized add-on | Version | Target authority | Adaptation decision |
| --- | ---: | --- | --- |
| Behaviour Records | 4.0 | Student Wellbeing, Safeguarding & Behaviour | Map categories, reviews and interventions; retire direct staff consequence writes |
| CBSE Examination | 4.0 | Examinations & Academic Quality | Map scholastic/co-scholastic evidence into governed exam and outcome contracts |
| GMeet Live Class | 7.0 | Live Classes | Replace provider-specific ownership with versioned Google Meet provider profile |
| Multi Branch | 4.0 | Tenant / Institution / Campus | Map branch scope to forced-RLS campus context; never create a second tenancy model |
| Online Course | 5.0 | LMS | Map course, content, enrollment, attempt and certificate behavior into the target learning graph |
| QR Code Attendance | 3.0 | Attendance & Presence | Map scans to replay-safe identity and attendance events |
| Quick Fees Create | 2.0 | Fees & Finance | Retire direct fee writes; map the quick workflow to immutable invoice and ledger commands |
| Thermal Print | 2.0 | Governed Document Center | Map receipt output to frozen snapshots, checksummed thermal jobs and delivery receipts |
| Two Factor Authentication | 4.0 | Identity & Access | Retire legacy secret storage; map policy to TOTP/WebAuthn broker contracts |
| WhatsApp Messaging | 1.0 | Communications | Map templates and delivery to consent, quiet-hours, retries and provider receipts |
| Zoom Live Class | 8.0 | Live Classes | Replace provider-specific ownership with versioned Zoom provider profile |

## Compatibility controls

Each version must record:

1. archive and manifest checksum;
2. Smart School 7.2 source compatibility;
3. target release compatibility;
4. database contract impact;
5. route and action mapping;
6. role and permission narrowing;
7. dependency and provider requirements;
8. target capability ownership;
9. collision findings and remediation;
10. activation impact and rollback preview; and
11. production-like runtime evidence before release.

## Upgrade and rollback

- Duplicate bundle checksums resolve to one source receipt.
- Activation requester and approver are different actor hashes.
- Critical or high open findings block approval.
- Rehearsal captures pre-upgrade and target checksums plus an exact rollback
  checkpoint.
- Installation stays quarantined until runtime evidence passes.
- Rollback uses a separate approver and cannot infer success from the request.

## Production boundary

The deterministic sample is intentionally `ready_for_production: false`.
Production activation must flow through the existing release candidate,
runtime evidence, UAT, go/no-go, cutover and rollback governance.
