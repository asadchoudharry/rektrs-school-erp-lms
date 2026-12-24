# Phase 2 platform subscription and billing acceptance

Status: **In progress — subscription/billing source complete; time-based proration hardening added, runtime verification pending**

Date: 14 December 2026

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


## 11 December 2026 — Time-based subscription proration source candidate

Immediate plan changes now calculate the signed delta between current and target immutable plan-version prices in proportion to the remaining seconds in the current monthly or yearly service period. The billing period is derived from billing_anchor_at (or subscription creation timestamp for older subscriptions), using anchor-relative no-overflow calendar boundaries. Minor-unit arithmetic uses integer quotient/remainder and symmetric half-up rounding; no floating-point money is used. Downgrades produce negative credit evidence. Next-cycle changes carry zero immediate proration and schedule at the actual next billing boundary rather than an assumed one-month offset.

Request-key serialization now precedes the absent-row read. New rows persist a stable intent checksum separately from time-dependent proration evidence, so an exact retry after time passes returns the original quote. Older rows without the intent checksum replay only when their original checksum can be reconstructed. Approval fails closed when the quoted billing period has expired or its period evidence is absent. The additive migration stores intent checksum, period start/end, calculation timestamp and anchor source. School fee ledgers remain a separate domain; PreSkool WFL-020 does not specify student-fee proration.

Ten Laravel Pest cases are added for monthly upgrade, yearly leap-year downgrade, next-cycle boundary, exact replay after time passes, request-key drift, stale approval, cycle mismatch, anchor-relative month-end and signed half-up rounding. Execution is blocked/unverified: container.exec returns ClientError even for pwd and php -v; the connected GitHub MCP exposes no workflow-dispatch action, and no GitHub Actions minutes were spent. Do not treat source assertions as runtime acceptance.


## 14 December 2026 — Supervisor cycle 657 verification boundary

The subscription request now binds exact replay to the requesting actor, serializes absent request keys before lookup, rejects a second pending/scheduled request for the same subscription, and calculates signed monthly/yearly remaining-period deltas from the currently published plan-version price. Future-effective published versions are excluded from the current-price lookup. Immediate upgrades/downgrades and next-cycle boundaries use integer minor-unit arithmetic; the quoted period evidence is immutable on replay and stale approval fails closed. The 12-case Pest file covers monthly upgrade, yearly leap-year downgrade, next-cycle scheduling, replay after time passes, request-key drift, stale approval, cycle mismatch, month-end, symmetric rounding, one-pending-change, requester-bound replay and currently published price selection.

Execution remains NOT RUN: local terminal access returned ClientError for Bash and /bin/sh probes. The connected GitHub tools expose no workflow-dispatch operation; existing workflow triggers target main/staging or pull requests into staging, not this chatgpt/* branch. No Actions minutes were spent. The subscription proration Pest tests, PostgreSQL execution, and approval-to-invoice/ledger posting remain unverified. See docs/SUPERVISOR_CYCLE_657_REPORT.md.


Static review for supervisor cycle 664: 14/14 source assertions passed, including the published/retired effective-version lookup and future-effective-version regression. These checks do not replace PHP/Pest execution. Both 12-case Pest suites remain NOT EXECUTED.
