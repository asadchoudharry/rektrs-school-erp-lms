# Phase 2 institution onboarding and provisioning acceptance

Status: **In progress — onboarding/provisioning source completion slice complete**

Date: 29 July 2026

## Accepted in this checkpoint

- New tenants, institutions and campuses remain in `onboarding` status until a
  governed activation decision completes.
- The setup wizard has seven immutable evidence steps: organization,
  region/locale, commercial contract, owner identity, academic setup, import
  rehearsal and launch readiness.
- Provisioning is idempotent and locks the first three steps to the accepted
  organization, region and commercial contract.
- Owner contact is retained only as a SHA-256 invitation hash; raw contact data
  is excluded from onboarding evidence.
- Smart School 7.2, governed CSV-template and manual-setup import plans record
  source/mapping/report checksums and exact row controls.
- Import plan review and tenant activation require a different authorized actor.
- Activation fails closed until all seven steps are complete, an import plan is
  approved and blocking items equal zero.
- Tenant, institution and campus activation happens atomically after approval.
- Five onboarding tables enforce and force PostgreSQL row-level security.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart expose the same six
  completion operations.
- SaaS Admin exposes an interactive **Institution setup command center**.
- The deterministic rehearsal passes **24 rows, 11/11 controls and zero
  blockers** while remaining explicitly not production evidence.

## Security and lifecycle invariants

1. Tenant provisioning and onboarding operations are idempotent.
2. Completed setup evidence cannot be replaced with different content.
3. Import review and tenant activation use maker-checker separation.
4. Client callbacks or UI state cannot activate an institution.
5. Raw source records, contact values, credentials and secrets are excluded
   from onboarding evidence.
6. Tenant context must match the path tenant for every tenant-bound operation.
7. An active tenant must have an activated onboarding run and approved
   activation request.

## Runtime gates still required

- Execute migrations and actions under PHP 8.3, Laravel 13 and PostgreSQL with
  forced RLS.
- Run cross-tenant, replay, concurrency and out-of-order onboarding journeys.
- Bind production mail, TOTP/WebAuthn, DNS/certificate and object-storage
  providers through secret references.
- Import an approved sanitized Smart School database using the accepted
  templates and resolve every blocking review item.
- Obtain authenticated institution-owner and platform-operations activation
  approvals.

This source-completion checkpoint must not be presented as a live production
tenant activation, provider, PostgreSQL or production-data acceptance.

## Fresh school setup (checkpoint 71)

New provisioning always uses `fresh_start`: organization, region/locale, commercial contract and verified empty database evidence are locked atomically. Owner identity, academic setup and launch readiness finish seven steps. Fresh activation needs no import plan; exact step keys, zero blockers, current empty-data evidence and an independent approver are checked at request and approval. Fresh tenants reject legacy plans/batches/SIS executors. Existing historical runs retain their original import-aware contract. Canonical runtime/live gates for checkpoint 71 are pending; authenticated owner onboarding remains unaccepted.
