# Rektrs project context

## Sources of truth

Use repository evidence in this order for current-state decisions:

1. `AGENTS.md` for the working contract.
2. `docs/project-memory.json` for machine-readable current state, module layers, external gates and next work.
3. Current source/config/migrations/tests for behavior.
4. Relevant acceptance document and `docs/FEATURE_COMPLETION_AUDIT.md` for human-readable truth.
5. ADRs/runbooks for durable decisions.

Do not use old chat checkpoints as a stronger source than current `staging`.

## Product and architecture

The project is a fresh multi-tenant School ERP + LMS SaaS. Smart School references inform feature/schema parity only. New tenants begin with no students, households, guardians or enrollments, and legacy records must not be imported. Fresh-data acceptance replaces legacy migration acceptance.

Verified architectural shape:

- Laravel 13 modular monolith backend in `apps/platform/`.
- React 19 / Next/Vinext root delivery and connected school workspaces.
- Flutter mobile application in `apps/mobile/`.
- Versioned OpenAPI plus generated TypeScript/Dart clients in `packages/api-contracts/`.
- PostgreSQL as authoritative relational store with tenant ownership and forced RLS.
- Valkey for cache/session/queue runtime.
- Queue worker and scheduler as persistent runtime processes.
- Docker Compose / Dokploy for staging.
- Gateway routes API/health to Laravel and other traffic to the frontend.

## Major bounded areas

Use `docs/project-memory.json` rather than hardcoding current completion states. Major verticals include:

- platform/tenancy/control plane;
- SIS and lifecycle;
- academics;
- admissions and finance;
- LMS and communications;
- HR/operations;
- family/safety/wellbeing;
- analytics/AI/extensions;
- Flutter mobile;
- migration/release/cutover.

## High-blast-radius coupling points

Treat these as shared architecture, not local helpers:

- `TenantContext` and PostgreSQL tenant scope/RLS setup;
- authorization definitions in application providers and membership abilities;
- immutable audit/replay evidence;
- server-owned numbering and idempotency identities;
- `packages/api-contracts/openapi.yaml` and generated clients;
- runtime acceptance scripts and expected tenant-table inventory;
- `compose.dokploy.yaml` persistent services/volumes;
- project truth/checkpoint documents.

## Completion language

Use exact evidence language:

- **source implemented**: code/contracts exist;
- **repository gate passed**: canonical GitHub/Laravel/PostgreSQL/Valkey evidence passed;
- **staging deployed**: live Dokploy origin and deployed commit were directly verified;
- **accepted**: the relevant six-layer acceptance requirements passed;
- **production ready**: only after the explicitly required provider/device, security/performance/accessibility, backup/restore, approved-data and authenticated UAT/cutover gates are satisfied.

