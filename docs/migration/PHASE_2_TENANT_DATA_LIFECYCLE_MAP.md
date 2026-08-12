# Smart School/Waveor → governed tenant data lifecycle map

| Legacy source | Target record | Migration rule |
| --- | --- | --- |
| Privacy and data-retention settings | `tenant_data_retention_policies` | Normalize reviewed dataset rules into a regional, versioned policy; reject unbounded or unknown datasets |
| Manual “do not delete” note | `tenant_legal_holds` | Replace free text with scoped hashed reference, reason, evidence, status and dual-controlled release |
| Account export/deletion request | `tenant_data_subject_requests` | Preserve pseudonymous subject identity, request type, jurisdiction, verification evidence and due date |
| Manual database or file export | `tenant_data_export_jobs` | Require purpose, legal basis, allowlisted scopes, separate approval, tenant-isolated object evidence and expiry |
| Subscription cancellation or school closure note | `tenant_offboarding_requests` | Rehearse reversible suspension with active policy, legal-hold count, final export, exact inventory and rollback plan |
| Key/object/database purge record | `tenant_destruction_receipts` | Accept only provider-attested, exact expected/destroyed totals with separate executor and verifier |
| Administrator activity log | `tenant_data_lifecycle_audit_receipts` | Keep event/aggregate identity and before/after/receipt checksums without direct identities or raw payloads |
| Migration totals | `tenant_data_lifecycle_reconciliation_runs` | Record exact policy, hold, request, export, offboarding, destruction and audit counts plus blockers |

## Do not migrate

- names, email addresses, phone numbers, IP addresses, access tokens, raw
  request bodies, file-system paths, KMS secrets or provider credentials;
- an unversioned retention value, unsupported residency region or mutable
  client-computed status;
- a legal hold with no scope/evidence, silent expiry or release by the placing
  actor;
- a privacy request without identity-verification evidence, jurisdiction and
  due date;
- a broad export with no purpose/legal basis, more than 72-hour availability or
  a foreign-tenant object reference;
- an offboarding approval with active holds, missing final export, missing
  rollback/key-destruction plan or requester self-approval;
- a deletion screenshot or administrator assertion in place of provider
  attestation and exact destruction totals; or
- an audit row that cannot link to a known lifecycle aggregate.

The included 32-row fixture is sanitized deterministic evidence and is **not
ready for production**. Production migration requires approved source data,
executable PostgreSQL/RLS, verified regional providers, legal/privacy review,
export/deletion workers and authenticated sign-off.
