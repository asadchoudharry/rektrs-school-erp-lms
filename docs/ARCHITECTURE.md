# Target architecture

## Status

This is the approved target shape. The Smart School 7.2 core source, install
schema and Waveor source are now audited, and the first reversible Laravel 13
control-plane slice exists. The Laravel runtime has not executed in the current
environment because PHP/Composer/PostgreSQL are unavailable.

## System boundaries

- `apps/platform`: Laravel 13 modular monolith source, tenant-aware web/API
  host, queues, scheduler and authorization policy enforcement.
- `apps/mobile`: future Flutter client consuming only the versioned API.
- `packages/api-contracts`: OpenAPI schemas, generated clients and compatibility
  fixtures.
- `packages/design-tokens`: shared visual primitives for web and mobile.
- `tools/legacy-audit`: deterministic, redacted evidence inventory.
- `tools/legacy-migration`: future idempotent extract/transform/load commands.
- `tools/data-reconciliation`: future count, total and orphan checks.

## Tenancy boundary

Tenant, campus and academic-session context must be resolved once at the edge
and passed explicitly to application services. Every tenant-owned table requires
`tenant_id`; campus-scoped records also require `campus_id`. Global scopes,
policies, unique indexes and automated cross-tenant tests form layered controls.
Missing context fails closed.

## Application shape

Use a modular monolith first: identity, people, academics, attendance, exams,
finance, learning, communication, transport, library, hostel, integrations and
reporting. Each module owns its domain services, policies, jobs, events and
persistence adapters. Cross-module writes go through application services; no
module reaches directly into another module's tables.

## Migration seam

Legacy identifiers are preserved in dedicated mapping tables. Compatibility
adapters may reproduce confirmed legacy API contracts while the Flutter client
moves to the versioned API. Dual-read or dual-write operation is permitted only
after the production data, behavioral invariants and rollback rules are
verified.

## Data and infrastructure

- PostgreSQL as the target relational store.
- Redis-compatible cache and queues.
- S3-compatible object storage with private-by-default objects and signed URLs.
- Centralized logs, metrics and traces with tenant identifiers hashed or
  redacted.
- Outbox-backed domain events for reliable asynchronous work.

## Decision gates

Reversible control-plane schema work may proceed from the audited install
schema. Business-rule acceptance, production authentication, finance/grade
parity and migration cutover require the sanitized production database,
verified legacy runtime and executable Laravel environment listed in
`docs/audit/source-gaps.md`.
