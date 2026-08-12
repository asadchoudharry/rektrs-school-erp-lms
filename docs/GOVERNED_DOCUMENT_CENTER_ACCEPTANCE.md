# Governed Documents, Reports & Print Center acceptance

Last updated: 30 July 2026.

## Accepted source boundary

The source now defines one tenant-safe output boundary for fee receipts, result
cards, student identity cards, admission letters, certificates, ledgers,
attendance reports and custom reports.

Accepted controls:

- Versioned templates bind layout, required fields, locale, page profile,
  allowed formats, redaction and release policy to immutable checksums.
- A different authorized actor approves every template version and every
  rendered artifact release.
- Reports render only from purpose-limited, expiring data snapshots whose source
  and frozen record counts match exactly.
- Render jobs bind the approved template, frozen snapshot, output format,
  watermark, redaction policy and input checksum.
- Artifacts stay quarantined until their content checksum, verification hash,
  storage-object hash, size and expiry evidence are recorded.
- Secure downloads, portal delivery, email and thermal/network printing retain
  only pseudonymous destination and provider-receipt hashes.
- Released artifacts can be revoked only under dual control; verification
  remains fail-closed after revocation.
- All nine document evidence tables use PostgreSQL forced tenant RLS.
- Laravel routes, OpenAPI and generated TypeScript/Dart clients expose nine
  governed operations.
- The interactive Document Center covers templates, frozen snapshots, rendering,
  release, thermal printing, secure delivery, QR verification, revocation and
  exact reconciliation.
- The sanitized rehearsal contains 36 evidence rows and passes 15/15 controls
  with zero blockers.

## Runtime gates still required

- Execute the migration and journeys with PHP 8.3+, Composer, Laravel 13,
  PostgreSQL, Valkey and real queue workers.
- Bind production PDF, XLSX, CSV, thermal 80mm and ZPL renderers.
- Bind tenant-isolated object storage, encryption, malware/DLP scanning and
  expiring signed-download providers.
- Execute concurrent render, duplicate delivery, printer retry, revocation race,
  storage isolation and forced-RLS attacks.
- Verify supported thermal and network printers with real receipt and label
  fixtures.
- Reconcile approved Smart School templates, report definitions, print settings
  and production data against exact snapshot/output totals.
- Complete WCAG 2.2 AA, English/Urdu/Arabic/RTL output inspection, authenticated
  business-owner approval and operational sign-off.

This checkpoint is source and sanitized-rehearsal evidence. It must not be
presented as completed production rendering, printing or delivery.

