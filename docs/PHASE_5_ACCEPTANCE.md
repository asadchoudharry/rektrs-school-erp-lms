# Phase 5 acceptance register

Last updated: 11 December 2026.

| Capability | Source | Interactive product | Executable acceptance |
| --- | --- | --- | --- |
| Admission campaigns and applications | Tenant-scoped schema, encrypted guardian contacts, institution/campus/session-locked campaign and academic references; advisory-serialized exact request fingerprint; fail-closed unverifiable legacy keys; one server-allocated application number, application, initial event and audit commit together; role-scoped overview/list reads | Connected decision pipeline; new-application composer remains explicit follow-up | Pending PostgreSQL/Pest/RLS and Docker/PostgreSQL execution; sequential source controls pass and the exact-replay feature is committed; HTTP/RLS and concurrent-submit attacks remain open |
| Duplicate application detection | Tenant/institution-bound deterministic identity hash, advisory serialization, active-status partial uniqueness and explicit review failure | Duplicate-safe workflow boundary visible | Pending Docker/PostgreSQL execution plus approved production collision and concurrent-submit fixtures |
| Admission decisions | Versioned lifecycle events, maker-checker action and actor/evidence-bound exact replay | Connected review → interview → waitlist/offer → acceptance | Repository PostgreSQL/Valkey replay and drift coverage passed; approved-data and authenticated role/conversion acceptance remain pending |
| Admission-to-enrollment conversion | Atomic accepted-application conversion persists the submitted DOB, locks tenant/institution/campus/session/class references, derives currency from the tenant, server-allocates student and any new household/family-account numbers, reuses one unambiguous sibling household/account and commits guardian, student, enrollment, lifecycle/event/audit evidence plus one durable exact-replay receipt | Accepted records expose one “Create enrollment” action; generic status transition cannot mark enrollment without records | Source controls pass and PostgreSQL sequential replay/rollback/sibling fixtures are committed; pending Docker/PostgreSQL execution, concurrent same-application/sibling attacks and approved duplicate reconciliation |
| Fee plans | Explicit stage/publish intent; absent-row identity serialized by transaction advisory lock; authenticated maker bound on server; a published version accepts only the original independent publisher plus exact staged/request fingerprint replay; payload or publisher drift fails closed | Connected fee-plan list and stage/publish controls | Exact publication-replay PostgreSQL coverage is part of checkpoint 64 and the final repository gate must pass before merge; approved-data, assignment/load and authenticated role acceptance remain pending |
| Fee assignments | Single and atomic bulk (up to 100) published-plan assignments to selected family accounts/learners; tenant-keyed sorted advisory locks, sorted account row locks, stable actor+intent fingerprint v2, backward-compatible v1 replay verification, plan-version/policy evidence and scoped family/student validation | Existing fee-plan assignment rehearsal; Laravel bulk endpoint and TypeScript/Flutter clients expose selected-row assignment | FeeAssignmentReplayIntegrityTest.php contains 23 cases covering exact replay, actor/payload drift, v1 fingerprint compatibility, replay after plan/account mutation, tenant-isolated keys, mixed bulk replay, atomic rollback, duplicate targets, whitespace-normalized keys, unknown fingerprint versions, audit fingerprint-version integrity, 100-row bounds, HTTP 201/200 and independent PostgreSQL advisory-lock sessions. NOT EXECUTED: container.exec returns ClientError before output; no Pest result is claimed. GitHub Actions were not used under the owner no-Actions direction. Real concurrent bulk HTTP stress and authenticated finance-role acceptance remain pending. SaaS plan proration is separate Phase 2 scope; PreSkool WFL-020 remains month/selection based and does not specify student-fee proration |
| Family accounts | Sibling-aware account over household, documents, payments and ledger; institution finance roles see their scope while student/guardian portal identities are limited to their linked household | Connected family list/detail and collection register | Pending household reconciliation and custody/sponsor tests |
| Invoice posting | Account, student, admission and fee-line references are locked to active tenant/institution/household plus published-plan currency; client totals and document numbers are rejected; bounded integer quantity, discount and tax derive every line/document total; an advisory-serialized request fingerprint permits only exact replay; one locked institution sequence allocation, document, lines and debit commit together | Connected family-account invoice composer with server sequence and period inputs | Unit/canonical-fingerprint and adversarial source controls pass; foreign-tenant, exact-replay, drift-rejection and single-number/single-ledger PostgreSQL features are committed; pending Docker execution, tax fixtures and concurrent-post attack execution |
| Payment collection | Exact-replay-only request fingerprint; legacy unverifiable replay fails closed; receipt number comes from one locked institution sequence; deterministic account/currency-scoped invoice locks; overflow/duplicate/allocation bounds; payment, allocations, balance changes and immutable credit commit once | Connected payment posting and deterministic open-document allocation | Sequential replay/drift source controls pass and PostgreSQL feature is committed; pending Docker concurrency plus cash/gateway/offline provider journeys |
| Gateway events | Signature-verifier contract; advisory-serialized provider/event identity; canonical payload drift rejection; signature/payload hashes; normalized event; internal receipt sequence and fixed-length derived payment key | Provider review boundary visible | PostgreSQL exact replay/drift feature committed; bind JazzCash, Easypaisa, Stripe, PayPal and 2Checkout sandboxes first |
| Gateway adapter catalog | Five explicit verification, event-identity, paid-state and capability profiles without stored credentials | Provider binding matrix | Official raw sandbox fixtures and credential bindings pending |
| Concessions and scholarships | Amount, reason, request/decision actors and immutable credit | Connected maker-checker approval desk | Pending policy and concurrent balance tests |
| Refunds | Original payment reference, refundable-balance check and immutable debit | Connected maker-checker approval desk | Pending provider-refund and allocation-reversal journeys |
| Family sub-ledger | Append-only debit/credit entries with control references and minimum-disclosure detail read | Connected ledger register and derived control totals | Pending accounting close and export tests |
| Receipt rendering | Posted-payment-only PDF/thermal jobs with checksum, requester, purpose and expiry | Receipt queue/rehearsal control | Bind renderer and tenant-isolated object storage; verify signed download expiry |
| Fee reminders | Channel, consent basis, quiet hours, hashed destination identity and maker-checker | Reminder approval rehearsal | Bind providers and verify consent/preference/suppression fixtures |
| Accounting close | Pending gateway/outbox guard, ledger controls and separate close approval | Connected request/approval action over visible accounting periods | PostgreSQL concurrency, backdate/freeze and accepted accounting fixtures pending |
| Finance exports | Purpose-limited CSV/XLSX/PDF jobs with checksums and expiry | Connected governed export queue | Bind renderers/object storage and verify tenant isolation/deletion |
| Legacy reconciliation | Deterministic sanitized fixture and blocking review report | Evidence boundary visible | Approved sanitized production database required |
| OpenAPI and typed clients | Eight read operations plus write contracts in TypeScript and Flutter/Dart snapshots | In-memory authenticated runtime adapter with role-withheld states | Live API and offline replay tests pending |

Phase 5 is **in progress — core repository PostgreSQL/Valkey runtime evidence now passes for the merged admissions and finance-receipt hardening slices, while fee-plan replay replacement, approved-data, provider and authenticated role acceptance remain pending**.

Eight admission/finance query operations and the connected source adapter are
now implemented. The hosted adapter is still partial: new-application, accepted
conversion, assignment, receipt and reminder inputs remain explicit follow-up
work and cannot fall back to simulated connected mutations.

“Source complete” means the normalized migration, models, actions, requests,
resources, routes, OpenAPI operations, typed clients, reconciliation fixture and
interactive workflow exist. It does not mean real balances were migrated,
provider credentials were configured or production accounting was accepted.

## Non-negotiable acceptance gates

1. PostgreSQL migrations and forced RLS policies execute successfully.
2. Cross-tenant HTTP, queue, webhook, ledger, export and receipt attacks fail
   closed.
3. Money remains integer minor units end to end; no float is accepted.
4. Fee-plan maker identity comes only from the authenticated actor; the maker
   cannot publish and the checker cannot alter the staged payload.
5. Duplicate invoice/payment idempotency keys can replay only the exact original
   request; a changed or legacy-unverifiable payload fails and cannot consume a
   number, alter an invoice balance or post another ledger entry. Duplicate
   provider references and gateway event IDs cannot post a second payment.
   Admission submission follows the same exact-replay rule: the client cannot
   choose an application number, and a retry cannot consume another number or
   create another application/event.
6. Payment allocations cannot exceed the payment or document open balance.
7. Posted ledger entries cannot be edited or deleted.
8. Concession/refund requester cannot approve the same adjustment.
9. Concessions cannot exceed open document balance; refunds cannot exceed the
   original refundable payment balance.
10. Gateway signature and replay checks pass against official sandbox fixtures.
11. Admission offer/rejection decisions retain a separate authorized actor.
12. Family, child, admission and sponsor relationships reconcile without
    duplicating balances.
13. Legacy documents, deposits, discounts and payment control totals reconcile
    or remain in a blocking review queue.
14. Invoice and receipt numbering are server allocated from their active
   institution sequences under row locks and bound to the exact request;
   rendered receipts are generated only from posted payments.
15. Admission application numbering is server allocated from the active
    institution sequence under the same application transaction; foreign
    campaign/program/class references and concurrent active duplicates fail
    before number allocation.
16. An accepted application reaches `enrolled` only through the atomic
    conversion action. The same transaction must create or reuse one
    unambiguous household/guardian and family account, create exactly one
    student and enrollment, persist the conversion receipt, and permit only
    the exact original replay. Legacy partial conversions fail closed.
17. Period close, taxes, currency and external accounting exports pass agreed
    business fixtures before production.


**Supervisor cycle 657 execution note (14 December 2026):** The branch chatgpt/phase76-fee-assignment-replay-20261211 contains the bulk source and Pest cases. Terminal execution was attempted with both Bash and /bin/sh; container.exec returned ClientError before any command output. No tests were run. See docs/SUPERVISOR_CYCLE_657_REPORT.md for the exact blocker and current verification boundary.


**Supervisor cycle 664 source-review note:** the bulk action's missing TenantContext import was restored. The 12-case fee-assignment Pest suite remains NOT EXECUTED; a 14/14 read-only source review is not runtime evidence. See docs/SUPERVISOR_CYCLE_664_REPORT.md.


**Supervisor cycle 667 (14 December 2026):** Fee-assignment request fingerprints are now versioned. New assignments persist a stable actor+request-intent fingerprint (v2), so an exact retry returns the original result even after referenced plan/account state changes. Existing rows without a version continue through the old v1 fingerprint calculation; rows without verifiable fingerprints remain fail-closed. Four replay/bulk regression cases were added. The suite now has 16 authored Pest cases and remains NOT EXECUTED because the terminal returned ClientError before command output. See docs/SUPERVISOR_CYCLE_667_REPORT.md.


**Cycle 667 source review:** 17/17 read-only source assertions passed. This is not Pest execution. The 16-case fee-assignment Pest suite remains NOT EXECUTED.


**Supervisor cycle 668:** Added fail-closed unknown-version, different-account key reuse, whitespace canonicalization, duplicate canonical bulk keys, over-100-row rejection and immutable audit fingerprint-version coverage. The fee-assignment Pest suite now contains 22 authored cases. container.exec still returns ClientError before output; all 22 remain NOT EXECUTED. See docs/SUPERVISOR_CYCLE_668_REPORT.md.


Cycle 668 static source review: 23/23 read-only assertions passed. This is not runtime/Pest evidence; all 22 fee-assignment Pest cases remain NOT EXECUTED.


**Supervisor cycle 671:** Exact replay now also verifies the immutable audit event's tenant, aggregate, fingerprint version, assignment-key hash and request fingerprint. Legacy v1 audit rows without an explicit version remain supported; missing, malformed or mismatched audit evidence fails closed. Added a regression case. Fee-assignment suite: 23 authored cases; proration suite: 12 authored cases. Both remain NOT EXECUTED because terminal execution is unavailable. See `docs/SUPERVISOR_CYCLE_671_REPORT.md`.
