# Laravel platform

This directory is the clean Laravel 13 application foundation for the new
School ERP + LMS. It is not a copy of the CodeIgniter application or a direct
upgrade of Wave.

## Implemented source slice

- Laravel 13 / PHP 8.3 baseline
- Official React starter architecture: Inertia 3, React 19, TypeScript,
  Tailwind 4
- Filament 5 reserved for the trusted platform-owner control plane
- PostgreSQL control-plane schema for plans, tenants, institutions, campuses,
  subscriptions, entitlements, idempotency, and immutable audit events
- Fail-closed request tenant context with PostgreSQL RLS defense-in-depth
- Idempotent tenant provisioning API action
- Platform authorization gate and source-level feature tests
- Complete Phase 3 SIS lifecycle state machine: enrollment, promotion,
  transfer, withdrawal, graduation and re-admission
- Sanitized migration-rehearsal ledger with deterministic checks and explicit
  duplicate/orphan review queues
- OpenAPI plus typed TypeScript and Flutter/Dart SIS client snapshots

## Validation boundary

The application now has committed Composer and npm dependency locks, complete
Laravel runtime configuration, a PHP/PostgreSQL/Valkey container definition,
and a fail-closed CI acceptance gate.

From the repository root, run:

```bash
bash scripts/runtime-acceptance.sh
```

That command builds the application image, starts PostgreSQL and Valkey,
applies every migration, boots Laravel, executes Pint, PHPStan and Pest,
proves non-superuser forced-RLS isolation across model/raw SQL/HTTP/cache/queue
paths, proves final-migration rollback/reapply, and records commit-bound
success/failure evidence with checksums for CI retention.

Phase 1B remains in progress until this exact command succeeds in a
Docker-capable runner. Source validation or an SQLite substitute must not be
reported as runtime acceptance.

No legacy configuration, Firebase credential, purchase code, database
credential, uploaded user file, or production identifier is copied here.
