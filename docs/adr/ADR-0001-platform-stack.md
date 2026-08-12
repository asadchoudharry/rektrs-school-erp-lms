# ADR-0001: Platform stack

- Status: Accepted as target; dependency lock pending
- Date: 27 July 2026

## Decision

Use a modular monolith on Laravel 13 with PHP 8.3 minimum (8.4 preferred after compatibility tests), PostgreSQL, Redis, queues/Horizon, Reverb, Scout with PostgreSQL search, Pennant, Pulse, OpenTelemetry, S3-compatible storage, and project-owned integration contracts.

Use the official Laravel React/Inertia architecture with React 19, strict TypeScript, Vite, Tailwind CSS 4, shadcn/Radix primitives, TanStack data tooling, and Playwright. Keep Flutter as a feature-first client generated from OpenAPI.

## Why

- The legacy add-ons are shared-process CodeIgniter overlays, so a networked microservice rewrite would multiply uncertainty.
- Strong bounded contexts and domain events preserve later extraction paths without distributed transactions during parity work.
- PostgreSQL provides constraints, RLS defense in depth, reporting primitives, and pgvector options.
- A shared versioned contract prevents the legacy mobile/API drift observed in the supplied source.

## Constraints

- No irreversible production schema before the core database is audited.
- No Octane/FrankenPHP before request/tenant state-leak and concurrency tests.
- No external search, vector database, or microservice without measured need and a new ADR.
- Exact versions must be resolved and locked in a PHP/Composer-capable environment.

## Consequences

The current web foundation is an isolated design-system implementation. It is not a substitute for the future Laravel/Inertia application and does not make backend parity claims.
