# API contracts

OpenAPI 3.1 will be the source of truth for `/api/v1`, TypeScript, and Dart clients.

Business schemas are not invented before the legacy core/database audit. The first contract will cover tenant context, institution, campus, academic session, identity, role assignment, audit metadata, consistent errors, cursor pagination, idempotency, localization, and rate-limit headers.

## Generated SIS client checkpoint

- `generated/typescript/sis-client.ts` contains the typed web contract for
  enrollment, promotion, transfer, withdrawal, graduation, re-admission and
  sanitized migration rehearsal recording.
- `apps/mobile/lib/api/generated/sis_api.dart` projects the same operations into
  Flutter without coupling the contract to a specific HTTP or offline package.
- Both clients fail locally when required academic-session context or a valid
  idempotency key is missing.

These are source-generated contract snapshots. Runtime acceptance still
requires a running Laravel API, contract tests and Flutter device integration.

## Generated platform-entitlements client checkpoint

- `generated/typescript/platform-entitlements-client.ts` covers versioned plan
  capability policies, expiring tenant overrides, replay-safe usage meters,
  rollouts, kill switches and exact reconciliation.
- `apps/mobile/lib/api/generated/platform_entitlements_api.dart` projects the
  same eight operations without treating cached mobile state as authority.
- Server-owned quota limits, optimistic versions, actor separation and tenant
  context remain part of the transport contract.

Runtime acceptance still requires PostgreSQL forced RLS, concurrent quota and
expiry tests, cache invalidation and enforcement across every protected
operation.

## Generated academic-operations client checkpoint

- `generated/typescript/academic-operations-client.ts` covers conflict-aware
  timetable entry, attendance submission, marks entry, result controls and
  report jobs.
- `apps/mobile/lib/api/generated/academic_operations_api.dart` projects the
  same Phase 4 operations into Flutter with offline-queue-friendly transport
  injection.
- Both clients require explicit tenant, institution, campus and academic
  session context; idempotent mutations fail before transport when their key
  is too short.
