# Phase 2 platform security and privacy migration map

## Source-to-target decisions

| Legacy or external evidence | Governed target | Migration rule |
| --- | --- | --- |
| Smart School privacy/configuration settings | `security_policy_versions` | Normalize only reviewed classification, retention, transfer and minor-safety checksums; never copy secrets |
| Account export/delete requests | `privacy_rights_requests` | Pseudonymize the subject, verify identity separately and derive the jurisdiction due date |
| Encryption/provider configuration | `security_key_rotation_requests` | Import references and version checksums only; never key material or application-readable secrets |
| Supplier contracts and questionnaires | `vendor_security_assessments` | Hash vendor references, DPAs and subprocessors; derive residual risk from reviewed findings |
| Pen-test, audit and incident findings | `security_findings` + events | Preserve strict lifecycle evidence and separate high-impact resolution verification |
| Country/certification workbooks | `compliance_attestations` | Import exact control totals, exceptions, scope and immutable evidence checksum |
| Administrative activity | `security_audit_receipts` | Rebuild append-only before/after checksum receipts linked to a governed aggregate |

## Do not migrate

- Plaintext names, emails, phone numbers or unverified identity documents into
  security-control tables.
- Passwords, API tokens, encryption keys, signing material or raw provider
  payloads.
- Unreviewed legal claims, expired attestations or certificates as current
  compliance truth.
- Legacy audit rows without a resolvable tenant and governed aggregate.
- A source status that claims a key rotation, deletion or external audit ran
  when no independently verifiable runtime receipt exists.

## Reconciliation

The sample maps **44 rows** and passes **18 controls** with zero blockers. It is
**not ready for production** until real RLS, KMS/provider, legal, independent
audit and approved-data evidence pass.
