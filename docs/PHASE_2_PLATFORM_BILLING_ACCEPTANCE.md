# Phase 2 platform subscription and billing acceptance

Status: **In progress — subscription/billing source completion slice complete**

Date: 29 July 2026

## Accepted in this checkpoint

- Commercial plan changes use immutable versions with integer minor-unit prices,
  checksum-locked entitlements and a different requesting/approving actor.
- Subscription changes require the expected current version, a published target
  plan version, matching tenant currency and server-derived proration evidence.
- Immediate changes atomically update the tenant plan and plan-sourced
  entitlements; next-cycle changes remain scheduled without rewriting history.
- Platform subscription invoices are separate from student/family fee ledgers.
- Invoice lines calculate net, tax and total in integer minor units and append
  balanced accounts-receivable, revenue and tax ledger entries.
- Gateway event identities are retained only as SHA-256 hashes. Raw webhook
  payloads, raw provider event IDs and signatures are not stored in billing
  tables.
- Gateway events require a provider-verifier seam, replay protection, matching
  invoice currency and a settlement amount no greater than the locked balance.
- Dunning resolution follows authoritative invoice settlement and does not let a
  client callback mark money paid.
- Eight tenant billing tables enforce and force PostgreSQL row-level security.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart clients expose the same
  seven governed billing operations.
- SaaS Admin exposes an interactive **Commercial truth center**.
- The deterministic sanitized rehearsal passes **34 rows, 10/10 controls and
  zero blockers** while remaining explicitly not production evidence.

## Security and accounting invariants

1. Plan, subscription, invoice and gateway idempotency keys cannot be replayed
   with different content.
2. Plan and subscription requests cannot be approved by their requesting actor.
3. Published plan versions and issued invoice lines are never updated in place.
4. Subscription version conflicts fail closed.
5. Money uses integer minor units and the ledger must balance debit to credit.
6. Only signed server-side gateway evidence can reduce a platform invoice
   balance.
7. School fee ledgers and SaaS subscription ledgers remain separate domains.
8. Direct customer identifiers, credentials, raw webhook bodies and plaintext
   provider event IDs are excluded from reconciliation evidence.

## Runtime gates still required

- Execute the migration and actions under PHP 8.3, Laravel 13 and PostgreSQL
  with forced RLS.
- Bind approved Stripe, PayPal, JazzCash, Easypaisa and 2Checkout sandbox
  signature verifiers through secret references.
- Run replay, out-of-order, partial-payment, duplicate-delivery, currency,
  proration and concurrent invoice-settlement tests.
- Bind approved tax profiles, invoice/credit-note rendering, object storage and
  accounting export adapters.
- Execute dunning workers, retry/expiry rules and notification consent policies.
- Import an approved sanitized Smart School/Waveor billing dataset and reconcile
  every plan, subscription, invoice, adjustment, event and money control total.

This source-completion checkpoint must not be presented as live billing,
provider, tax, accounting or production migration acceptance.
