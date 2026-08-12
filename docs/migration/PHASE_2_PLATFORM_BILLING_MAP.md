# Phase 2 platform billing migration map

## Scope

This map covers platform-owner subscriptions and SaaS billing only. Student
fees, family accounts, receipts and school accounting remain in Phase 5.

| Legacy / Waveor evidence | Governed target | Rule |
| --- | --- | --- |
| Plans and interval prices | `plans` + `plan_versions` | Convert prices to integer minor units; publish through maker-checker |
| Tenant subscriptions and trials | `subscriptions` + `subscription_change_requests` | Preserve current version, cycle and legacy reference; never overwrite history |
| Feature flags and limits | `feature_entitlements` | Apply published plan evidence; preserve explicit tenant overrides separately |
| Platform invoices | `platform_invoices` + `platform_invoice_lines` | Recalculate line/tax/total controls; reject drift |
| Subscription payments | `platform_gateway_events` + `platform_ledger_entries` | Hash provider event identity; require signed server evidence and balanced entries |
| Usage/capacity readings | `platform_usage_snapshots` | Preserve source checksum, meter window and non-negative quantity |
| Failed renewals | `platform_dunning_cases` | Rebuild from open balances; do not infer settlement from a browser callback |
| Import control totals | `platform_billing_reconciliation_runs` | Row, invoice, debit, credit and gateway controls must match exactly |

## Do not migrate

- Plaintext gateway keys, webhook secrets, passwords or access tokens.
- Raw provider webhook payloads or signatures.
- Direct contact data into billing evidence or reconciliation fixtures.
- Browser/client payment-success flags as settlement truth.
- Floating-point prices or calculated money.
- Duplicate invoices, orphan lines, unbalanced ledger entries or self-approved
  plan/subscription changes.
- Student/family fee transactions into the platform subscription ledger.

## Rehearsal result

The supplied sanitized fixture produces **34 source rows, 34 target rows, 10/10
controls and zero blockers**. Its invoice total is **477,700 minor units** and
both ledger sides are **709,875 minor units**.

This is ready for deterministic sanitized rehearsal and **not ready for
production**. Approved production extracts, PostgreSQL execution, provider
sandboxes, tax/accounting review and rollback evidence remain mandatory.
