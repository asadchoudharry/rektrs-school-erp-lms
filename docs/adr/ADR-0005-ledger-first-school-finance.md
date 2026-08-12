# ADR-0005: Ledger-first school finance

**Status:** Accepted for Phase 5 source implementation  
**Date:** 28 July 2026

## Decision

The new platform will not treat an editable student-fee deposit row as the
authoritative balance. A family account balance is derived from append-only,
tenant-scoped debit and credit ledger entries:

- invoice and refund postings are debits;
- payments, concessions and credit notes are credits;
- allocations reduce a document's open amount but never mutate the original
  payment amount;
- corrections post reversals or new adjustments instead of editing or deleting
  posted evidence;
- all money is stored as integer minor units with an ISO 4217 currency;
- a family account can represent several siblings while every document may
  still identify its student or admission application.

## Why

Smart School 7.2 exposes useful fee groups, fee masters, student assignments,
deposits, discounts, offline payments, online admission payments, reports and
gateway adapters. Its storage and controller boundaries do not provide the
immutable, replay-safe and family-level evidence required by the target SaaS
platform.

The ledger-first model makes these controls explicit:

1. one tenant and currency per account;
2. idempotent collection with unique receipt and provider identities;
3. payment allocation cannot exceed either the payment amount or document open
   amount;
4. maker-checker approval for concessions and refunds;
5. signed, replay-protected gateway events;
6. reversible legacy-ID and control-total reconciliation.

## Consequences

- Existing Smart School balances must be reconstructed and reconciled from fee
  master, deposit, discount, transport, offline and admission-payment evidence.
- A production migration cannot silently invent missing receipts or merge
  duplicate provider references.
- General-ledger integration, taxes, close periods and revenue recognition can
  extend this sub-ledger without changing the family account contract.
- Thermal and PDF receipts become rendered evidence from a posted payment, not
  the authority that creates it.
