# Governed Document Center migration map

Last updated: 30 July 2026.

## Source-to-target rules

| Legacy source | Governed target | Required control |
| --- | --- | --- |
| Smart School report/template definitions | `tenant_document_templates` | Stable hashed template key, explicit version, layout/policy checksums and independent approval |
| Report filters and selected records | `tenant_document_snapshots` | Purpose, classification, subject-scope hash, query signature, exact record totals, checksum and expiry |
| PDF/XLSX/CSV/thermal jobs | `tenant_document_render_jobs` | Approved template, frozen snapshot, output profile, watermark/redaction policy, idempotency and expiry |
| Stored report files | `tenant_document_artifacts` | Tenant object-key hash, content checksum, verification hash, media type, size/count controls and quarantine |
| Manual report release | `tenant_document_release_approvals` | Artifact checksum, separate requester/approver and immutable evidence |
| Download/email/portal/print history | `tenant_document_delivery_receipts` | Hashed destination/provider receipt, bounded copies, channel, timestamp and replay-safe key |
| Cancelled or invalid output | `tenant_document_revocations` | Reason/evidence checksum, separate request/verifier and public verification denial |
| Control totals | `tenant_document_reconciliation_runs` | Snapshot = rendered counts plus exact artifact, release, delivery and revocation totals |

## Do not migrate

- Raw email addresses, phone numbers, printer IPs, spool credentials or provider
  access tokens.
- Unversioned mutable templates or ad-hoc report SQL.
- Public object-storage keys, unsigned URLs or shared tenant folders.
- Output files without content checksums and retention/expiry evidence.
- Historical print-success flags without a bounded copy count and provider
  receipt.
- Revocations that were not independently verified.

## Rehearsal decision

The included sanitized fixture is **not ready for production**. It is suitable
only for deterministic contract testing. Production acceptance requires the
approved source inventory, real render/storage/printer providers, forced-RLS
execution, adversarial concurrency and authenticated sign-offs.

