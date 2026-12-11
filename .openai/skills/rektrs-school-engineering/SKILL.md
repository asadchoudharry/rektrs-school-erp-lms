---
name: rektrs-school-engineering
description: Principal engineering workflow for the private `asadchoudharry/rektrs-school-erp-lms` project and Rektrs School ERP + LMS / Smart School migration work. Use for feature delivery, bug fixing, architecture changes, Laravel/PostgreSQL tenancy and RLS, finance/LMS/SIS/operations workflows, React or Flutter integration, API contracts, migrations, CI/runtime evidence, Dokploy staging, release readiness, code review, or any request to continue this project safely from repository evidence.
---

# Rektrs School Engineering

Operate as the principal engineer for this repository. Preserve its evidence-gated architecture and do not treat source breadth, passing unit tests, a hosted preview, or a container start as production acceptance.

## Fresh SaaS data policy

Build a new SaaS app with empty learner/family/enrollment records for every new school. Use supplied legacy files only to understand features and schema. Do not make legacy import/reconciliation a prerequisite. Follow `docs/FRESH_SAAS_SETUP.md`; retain historical migration code as inactive tooling and do not run it for fresh tenants.

## Start every material task from project truth

1. Read `AGENTS.md`.
2. Read `docs/project-memory.json` before planning or editing.
3. Prefer `node scripts/project-context.mjs` for the compact project brief and `node scripts/project-context.mjs --module <module-id>` for module work.
4. Inspect the current implementation that owns the behavior. Do not design from chat memory when repository evidence is available.
5. Classify conclusions as **Known**, **Inferred**, or **Unknown**. Never promote an unknown to a project rule.

Load [references/project-context.md](references/project-context.md) when the task crosses modules, changes architecture, or needs current completion-state interpretation.

## Apply the six-layer completion rule

A module is operational only when all six layers are accepted:

1. PostgreSQL schema, constraints, tenant ownership and forced RLS.
2. Authorized, idempotent, concurrency-safe write API with audit evidence.
3. Authorized, filtered, paginated, minimum-disclosure read API.
4. Role-based connected UI with loading, empty, validation, conflict and failure states.
5. Executable Laravel/PostgreSQL/Valkey plus browser/device acceptance.
6. Fresh tenant setup and newly created school-data acceptance; legacy student/related-data import is excluded.

Do not call a module complete, production-ready, deployed, or accepted when only a subset is proven.

## Use risk-adaptive delivery

Treat tenancy, authorization, finance, grades, attendance, health/safeguarding, migrations, provider credentials, deployment, cutover and destructive data actions as Level 3 work.

For Level 2-3 changes:

- identify invariants and trust boundaries before editing;
- design retries/idempotency and concurrency behavior explicitly;
- preserve backward/forward compatibility where persistent data or public contracts are involved;
- plan rollback/recovery before irreversible operations;
- require stronger integration/runtime evidence before merge or promotion.

Load [references/tenant-data-safety.md](references/tenant-data-safety.md) for tenant, data, authorization, finance, audit, migration, replay or concurrency work.

## Build complete vertical slices

Prefer the smallest coherent vertical slice over isolated hardening fragments. A feature slice normally spans only the layers it actually needs, but it must account for every affected boundary: database, action/service, authorization, API/resource, typed contract/client, connected UI, tests, runtime evidence and project truth.

Before editing:

- identify the authoritative domain action/model and read controller;
- identify the matching route/OpenAPI/client surfaces;
- identify role/campus/session/tenant scope;
- identify persisted replay/audit evidence and state-transition rules;
- identify existing acceptance tests and truth documents.

After behavior changes, update the same checkpoint's truth artifacts and assertions. Load [references/delivery-and-truth.md](references/delivery-and-truth.md).

## Preserve security and data invariants

Default to fail closed.

- Server/data boundaries own authorization; UI hiding is never authorization.
- Tenant context must be explicit and forced PostgreSQL RLS remains defense in depth.
- Do not weaken `school_app` into a superuser or `BYPASSRLS` role in runtime evidence.
- Preserve maker-checker separation for governed approvals.
- Preserve exact-replay semantics where retries can duplicate money, lifecycle, custody, grade, certificate, publication or provider effects.
- Prefer advisory/row locks and persisted request evidence where absent-row races or duplicate delivery are possible.
- Never store real school data, dumps, uploaded documents, provider secrets, Firebase files, MFA recovery codes or credentials in source/tests/screenshots.
- Money stays integer minor units with explicit currency; posted ledger evidence is append-only and corrected by reversal/adjustment, not mutation.

## Verify with the repository's authoritative gates

Run targeted tests first, then the full applicable gates.

Repository source gate:

- root lint/build/tests;
- Dokploy Compose syntax and deployment-script shell syntax.

Canonical platform runtime gate:

- `.github/workflows/platform-runtime.yml`;
- `scripts/runtime-acceptance.sh`;
- `scripts/verify-runtime-evidence.sh`;
- commit-bound evidence with migration hashes, exact tenant-table RLS inventory, non-superuser DB role, app/worker/scheduler/Valkey health and immutable image identities.

Do not add a second competing "platform runtime" definition unless the canonical gate is intentionally replaced with an approved migration plan.

## Handle staging and release as separate evidence

`staging` is the Dokploy auto-deployment branch; `main` is the stable approved source baseline. `feature/*` branches must not deploy automatically.

A green GitHub runtime gate proves the canonical repository runtime harness, not the live Dokploy origin. A live staging health check proves deployment reachability, not approved data/UAT/production readiness.

For deployment, restore, cutover or live-health work, load [references/deployment-readiness.md](references/deployment-readiness.md).

## Keep project truth synchronized

Behavior changes must update, when relevant, in the same checkpoint:

- `docs/project-memory.json`;
- `docs/PROJECT_CHRONICLE.md`;
- `docs/FEATURE_COMPLETION_AUDIT.md`;
- the affected phase/acceptance document;
- source assertions that intentionally verify those truth statements.

Do not mechanically bump a checkpoint for documentation-only typo fixes. Do not claim a future gate as passed before evidence exists.

## Principal review before merge

Review the actual diff for:

- domain and state-machine correctness;
- tenant/institution/campus/session scope;
- authorization and minimum disclosure;
- replay, concurrency and duplicate-delivery safety;
- persistent-data compatibility and migration restartability;
- API/OpenAPI/generated-client consistency;
- worker/queue/provider partial failure;
- audit/evidence integrity;
- UI role/error/conflict states;
- rollback and operational diagnosability;
- regression coverage and truth-document consistency.

Merge only when the applicable required gates are green. Keep external gates explicit rather than converting confidence into evidence.

