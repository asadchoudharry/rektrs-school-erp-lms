# First production vertical slice

## Goal

Provision one tenant safely and let its owner enter the correct institution, campus, and academic session context without access to any other tenant.

## End-to-end path

1. Platform admin creates a tenant and plan entitlement.
2. Tenant context is established once and fails closed when missing.
3. Institution and campus are created under that tenant.
4. Academic session is created in the campus time zone.
5. Owner identity is invited, verifies access, enables MFA, and receives scoped roles.
6. Owner switches campus/session context explicitly.
7. Every write emits an immutable audit event.
8. API, queue, cache, export, file, search, realtime, and AI retrieval attempts with a foreign tenant identifier are denied and tested.

## Acceptance evidence

- Laravel feature/API tests
- PostgreSQL constraint and RLS-defense tests
- Queue/context reset tests
- Policy and impersonation tests
- React component and Playwright journey tests
- OpenAPI contract and generated TypeScript/Dart clients
- Threat-model update
- Feature parity rows and migration mapping

## Current implementation state

The plan, tenant, institution, campus, subscription, entitlement, idempotency
and audit schema plus provisioning API source are implemented in
`apps/platform`.

The governed onboarding completion boundary is also source-complete:

- new institutions remain in onboarding until seven evidence steps are locked;
- Smart School 7.2/template imports use exact row controls and separate review;
- owner identity, academic setup and launch readiness are explicit gates;
- activation requires seven completed steps, zero blockers and maker-checker
  approval; and
- OpenAPI, TypeScript, Flutter/Dart and deterministic 24-row/11-control
  reconciliation use the same contract.

The next academic/SIS segment is also source-complete:

- academic session, program, class, section, subject and offering schema;
- tenant membership permission and MFA enforcement seam;
- normalized household, guardian and student records;
- one idempotent enrollment transaction;
- one atomic annual-promotion transaction;
- lifecycle events, audit evidence and reversible legacy-record links; and
- OpenAPI plus Laravel feature-test contracts.

Invitation acceptance, MFA enrollment/recovery, DNS verification and support
session governance are source-complete. Their real providers and all
cross-boundary isolation tests remain acceptance work rather than
claimed-complete runtime behavior.

## Remaining acceptance gate

Run Composer resolution, control-plane/onboarding/identity/SIS migrations,
Pest/PHPStan/Pint and PostgreSQL RLS tests in the PHP delivery runtime. Bind
mail/MFA/DNS providers, obtain authenticated activation approvals, import an
approved sanitized Smart School database and reconcile every onboarding step,
session, class, section, student, household, guardian and enrollment before
production acceptance.
