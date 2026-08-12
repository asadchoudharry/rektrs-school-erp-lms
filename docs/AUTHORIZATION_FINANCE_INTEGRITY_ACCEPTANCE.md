# Tenant authorization and finance integrity acceptance

Last updated: 1 August 2026.

Status: **Source controls accepted; integrated PostgreSQL runtime pending.**

## Accepted source boundary

- Wellbeing, family engagement, campus safety, career/alumni and curriculum
  Gates resolve permissions from the selected active tenant membership.
- A global school role no longer grants a user authority in another tenant.
- Platform superadmins reach tenant Gates only through a request-scoped grant
  created after a tenant-approved support session passes tenant, scope and
  expiry checks; direct action invocation has no standing bypass.
- The PostgreSQL feature suite authenticates Tenant A's actor, selects Tenant B,
  grants only `family_engagement.read`, and requires unrelated sensitive Gates
  plus a curriculum HTTP request to deny access.
- Fee-plan `created_by` is never accepted from the client. The first authorized
  actor explicitly stages a draft; the tenant/code/version identity is protected
  by a PostgreSQL transaction advisory lock even before a row exists; only a
  different authorized actor can explicitly publish the frozen fingerprint.
- Invoice account, student, admission application and referenced fee-plan lines
  are locked and checked against the active tenant/institution, household and
  published plan currency before posting.
- Invoice line and document totals are absent from write contracts. Scaled
  quantity, discount and tax inputs are reconciled with integer minor-unit
  arithmetic before the invoice and immutable ledger debit are created.
- Invoice numbers are absent from write contracts. A tenant/institution-bound
  active sequence is locked and allocates the number in the same transaction.
- The scoped idempotency identity is advisory-serialized before any absent-row
  check. An exact canonical request replays the original document; changed
  evidence fails before number allocation, document creation or ledger posting.
- The shared admission and payment idempotency inserts now satisfy the actual
  runtime table contract (`id`, `created_at`, `expires_at`) and no longer write
  the nonexistent `updated_at` column.
- Payment requests are advisory-serialized and canonical-fingerprint bound.
  Exact retries return the original payment; changed or legacy-unverifiable
  requests fail before receipt allocation, balance mutation or ledger credit.
- Receipt numbers are absent from write contracts and allocated from a locked
  tenant/institution receipt sequence. Invoice allocations lock in stable ID
  order and validate active account, currency, duplicate, open-balance and
  checked-integer boundaries before any payment is created.
- Verified gateway events advisory-serialize the provider/event identity and
  bind it to the canonical payload. A changed replay fails; paid events resolve
  the active internal receipt sequence and use a fixed-length derived payment
  key instead of trusting a provider receipt number.

## Executed evidence

| Gate | Result |
| --- | --- |
| Targeted admissions/finance source controls | Passed, 25/25 |
| Changed payment/gateway-delta PHP 8.3 syntax checks | Passed, 8/8 |
| Complete source/compiled-site regression | Passed, 366/366 |
| Root lint | Passed |
| Verified production build and Sites artifact | Passed |
| Prior accepted PHP unit suite | Passed, 5/5 tests and 31 assertions |
| New canonical-fingerprint, invoice/payment/gateway replay and allocation features | Committed; pending locked Composer/Docker runtime |
| PostgreSQL feature, migration, Pint and PHPStan execution for this delta | Pending Docker-capable runner |

## Promotion boundary

This checkpoint does not promote R1 or production readiness. The committed
feature tests must execute inside `scripts/runtime-acceptance.sh` with the
non-superuser PostgreSQL role, forced RLS, persistent Valkey worker and the
commit/run/checksum-bound evidence verifier. Approved production data,
providers/devices, mobile-store evidence, security/performance/accessibility,
backup/restore and authenticated UAT/cutover remain separate open gates.
