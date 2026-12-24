# Shared Session Admissions & Finance Acceptance

This slice moves the canonical `/admissions` and `/finance` routes onto the existing authenticated School session.

## Implemented boundary

- No second admissions/finance sign-in and no manual tenant, institution, campus, academic-session, numbering-sequence or section UUID entry.
- Staff workspace context is read through `/api/v1/finance/workspace-context` under `auth:sanctum`, `tenant.context`, `tenant.access` and the existing forced PostgreSQL tenant RLS policy.
- The context response exposes only current academic-session metadata, active admission campaigns, exact active sequence references needed by authorized commands and granular capability booleans. Sequence counters, formats, key hashes and allocations are not returned.
- Admissions uses live overview/application reads, server-numbered application submission, governed state transitions and the existing atomic accepted-admission conversion.
- Atomic conversion selects a live academic section and supplies the server-discovered STUDENT, HOUSEHOLD and FAMILY_ACCOUNT sequence references without permitting caller-owned numbers.
- Finance uses live fee-plan, family-account, immutable ledger, adjustment and operations reads.
- Fee plans preserve staged/published maker-checker semantics; family plan assignment uses a unique assignment key.
- Invoices and payments use integer minor units, exact idempotency keys and server-discovered FINANCE_INVOICE / FINANCE_RECEIPT sequences.
- Concession/refund decisions, receipt jobs, reminder maker-checker, accounting-period request/decision and purpose-bound exports call only existing generated API operations.
- Student/guardian finance sessions do not call the staff workspace-context, fee-plan, adjustment or operations reads. They remain restricted to linked family finance reads returned by the existing portal scope.
- The browser does not persist credentials, access tokens or technical context in localStorage, sessionStorage or IndexedDB.

## Explicitly not invented

- No concession/refund request-creation endpoint is fabricated where the current generated contract only exposes decisions.
- No artifact download endpoint is fabricated for receipt/export jobs.
- No provider secret, gateway credential, numbering counter, sequence hash or allocation material is exposed to the browser.

## Acceptance boundary

Source quality and PostgreSQL runtime acceptance must pass on the exact feature head before promotion to `staging`. Promotion of this slice is not a production-readiness claim; provider, approved-data reconciliation, role UAT, security, performance, mobile/device and cutover gates remain separate.
