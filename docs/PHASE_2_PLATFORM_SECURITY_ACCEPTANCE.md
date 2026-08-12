# Phase 2 — Platform security, privacy and compliance acceptance

Status: **Source completion slice complete. Runtime security acceptance remains open.**

## Accepted source boundary

- Nine tenant-scoped tables force PostgreSQL row-level security for policy
  versions, privacy rights, key rotations, vendor assessments, findings and
  events, attestations, audit receipts and reconciliation runs.
- Security policies version classification, retention, residency/transfer and
  minor-safety evidence; publishing requires a different approval actor.
- Privacy rights requests retain only pseudonymous subject references. Their due
  dates are derived by jurisdiction and decisions require maker-checker
  separation.
- Encryption-key references and versions are hashed. Rotation needs a dry run,
  rollback proof, expiry and separate approval, and source code never marks a
  provider rotation as executed.
- Vendor residual risk and approval status are derived from finding counts.
  Vendor identity, subprocessors and DPAs are represented by references and
  checksums rather than plaintext payloads.
- Security findings follow a strict open, triaged, mitigated/risk-accepted and
  resolved lifecycle. High-impact owners cannot verify their own resolution.
- Compliance attestations keep exact control totals, exception truth, framework
  scope, expiry and immutable evidence-bundle checksums.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart clients expose the same
  eleven operations.

## Sanitized acceptance evidence

The deterministic Smart School rehearsal contains **44 source rows** and passes
**18 of 18 controls** with zero blockers. The fixture deliberately remains
`ready_for_production: false`.

The adversarial suite rejects direct identifiers/secrets, foreign-tenant rows,
non-monotonic policy versions, self-approval, rights-deadline drift, unchanged
key versions, weak vendor-risk derivation, invalid finding transitions,
self-verified high findings, impossible attestation totals and orphan audit
receipts.

## Runtime gates still required

- Execute migrations and adversarial RLS/Pest/concurrency tests in real
  PHP/Laravel/PostgreSQL/Valkey environments.
- Bind KMS/HSM, secret broker, malware scanner, DLP, SIEM/OpenTelemetry,
  retention/deletion workers and approved provider evidence.
- Complete legal review for each country/institution pack, including guardian
  consent, under-18 safeguards, data-transfer assessments and legal holds.
- Perform independent penetration, privacy, supplier and compliance audits.
- Reconcile an approved sanitized production database and resolve every
  exception with authenticated reviewers.

The UI is a governed source rehearsal and must not be presented as a completed
external audit, live KMS rotation or production compliance certification.
