# Integration, API & Webhook Control Center acceptance

Date: 30 July 2026

## Accepted source boundary

- Nine tenant-owned tables preserve versioned provider profiles, secret-manager
  references, scoped service accounts, inbound webhook evidence, outbound
  delivery attempts, short-lived health probes, atomic rate-limit windows,
  reconciliations and immutable audit receipts.
- PostgreSQL policies enable and force tenant RLS for every integration table.
- Provider configuration is immutable and versioned. A pending profile becomes
  active only after a different authorized actor approves the exact
  configuration checksum; the previous version is superseded.
- Endpoint origins, provider event identities, subjects and actors are hashed.
  Raw credentials, access tokens, webhook bodies, destinations and responses
  are never stored in the integration control tables.
- Secret rotation accepts only approved secret-manager references. Versions
  advance monotonically, previous references are revoked and request/approval
  actors must differ.
- Service accounts are scoped, rate-limited, pseudonymous, maker-checker
  approved and limited to 90 days.
- Inbound provider events are idempotent. Invalid signatures and stale
  timestamps remain quarantined; release requires exact trusted evidence,
  actor separation and a bounded replay count.
- Outbound delivery attempts use deterministic identities, monotonic attempt
  numbers, server-owned rate windows and a maximum of five attempts before
  dead-letter review.
- Health evidence is recorded by an authorized worker and expires within 15
  minutes; the client cannot claim permanent provider health.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart expose the same ten
  governed operations, including the read-only provider catalog.
- The interactive Integration Center covers profile approval, secret-reference
  rotation, service-account issuance, webhook quarantine/release, delivery
  retry, provider health and reconciliation.

## Deterministic rehearsal

The sanitized fixture contains **42 evidence rows** and passes **17/17
controls** with zero blockers. It contains no direct learner, guardian,
employee, provider user or credential value and always reports
`ready_for_production: false`.

## Runtime gates still required

1. Execute the migration and operations on PostgreSQL with forced-RLS,
   cross-tenant HTTP/job/cache/webhook attacks and authenticated policy tests.
2. Bind real Vault/KMS/Key Vault/Secrets Manager references without exposing
   secret material to application logs, database rows, exports or support.
3. Execute official Stripe, PayPal, JazzCash, Easypaisa, 2Checkout, Zoom,
   Google Meet, BigBlueButton, messaging, storage, OpenAI, ERP and device
   sandbox fixtures.
4. Prove signature verification, clock-skew, duplicate delivery, provider
   outage, rate-limit, retry/dead-letter and concurrent rotation behavior.
5. Reconcile approved school/provider evidence and complete authenticated UAT
   for platform owners, institution owners, finance, academic, communications,
   AI, storage and operations administrators.

This checkpoint must not be presented as live provider connectivity, a stored
production credential or authority to perform external side effects.
