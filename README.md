# School ERP + LMS

Fresh multi-tenant School ERP + LMS SaaS built on a Laravel 13 modular monolith,
a React/Vinext school workspace and a shared Flutter API contract. Smart School
7.2 is feature/schema reference only: new tenants start empty and legacy
students, households, guardians and enrollments are never imported. Inertia
carries the platform/onboarding pages (owner claim, MFA, school application and
review, day-one, initial academics).

## GitHub and Dokploy delivery

This private repository is the source of truth for the staging runtime:

- `main` — stable, approved source baseline;
- `staging` — Dokploy auto-deployment branch for `staging.rektrs.com`;
- `feature/*` — isolated changes that do not deploy automatically.

Dokploy must use `./compose.dokploy.yaml`, route the domain to service
`gateway` on container port `8080`, and keep Isolated Deployment enabled.
Vercel is not a deployment target for this repository. See `INSTALL-DOKPLOY.md`
for setup, secrets, first-owner bootstrap, health-check and backup procedure.
The former `compose.staging.yaml` path is profile-gated and retired.

## Current evidence-gated state

The machine-readable project status is `docs/project-memory.json`:
latest verified checkpoint 72 and production **NO-GO**. Its last retained
Dokploy live-smoke evidence is dated 2026-10-04. Later source changes are not
assumed deployed or accepted until exact-head repository gates and live
Dokploy marker/health evidence are verified.

Phase 0 is complete for the authorized sources now supplied:

- Smart School 7.2 core application and 196-table install schema;
- 236 core controllers, 1,796 public actions, 154 models and 852 views;
- 6 legacy staff roles, 30 permission groups, 244 categories and 466
  role-permission assignments;
- Waveor 3.0.6 SaaS source with 13 explicit adaptation decisions;
- 11 authorized add-ons and 79 add-on table identifiers;
- Flutter 5.0.0+1, 89 screens and its CodeIgniter mobile API companion;
- 2,848 combined core/add-on/mobile inferred actions;
- 12 UI references plus redacted secret, license, integration, report, API and
  feature-parity maps.

The source/schema and Waveor feature-reference work is complete. Legacy
database migration is permanently excluded. Fresh-tenant setup, newly entered
school-data acceptance and a PHP/Composer/PostgreSQL delivery runtime remain
separate acceptance requirements.

## Active implementation

- Responsive full-product shell with SaaS Admin and phase Delivery Center
- 25 domain workspaces, 280+ mapped capabilities and 28 role groups
- Laravel 13 / Inertia 3 / React 19 / Filament 5 source baseline
- PostgreSQL control-plane schema
- Fail-closed tenant context and RLS setup
- Idempotent tenant provisioning API source and OpenAPI contract
- Source-level provisioning, authorization and context tests
- Production Readiness Center with reversible migration, hardening, UAT,
  restore, cutover and rollback governance
- Add-on Compatibility, Activation & Upgrade Control Center with all 11
  authorized packages mapped to target-native bounded contexts
- Phase 10 deterministic rehearsal: 48 rows, 15 controls, zero blockers and an
  explicit `ready_for_production: false` result until runtime evidence exists
- Authorized add-on rehearsal: 64 rows, 24 controls, zero blockers and
  reversible activation evidence

Phase 1B and Phase 2C remain **in progress** until Laravel dependencies,
migrations, PostgreSQL policies and executable tests pass.

## Review the work

- `docs/PHASE_STATUS.md` — completed, active and remaining phases
- `docs/audit/report-summary.md` — verified source counts
- `docs/audit/source-gaps.md` — remaining evidence/runtime gates
- `docs/FEATURE_PARITY_MATRIX.md` — legacy and target scope
- `docs/WAVEOR_INTEGRATION.md` — Waveor adaptation decisions
- `apps/platform/` — Laravel 13 control-plane source slice
- `packages/api-contracts/openapi.yaml` — versioned provisioning contract
- `tools/legacy-audit/audit_core_wave.mjs` — reproducible redacted core/Wave audit

## Root delivery interface

```bash
npm run dev
npm run lint
npm test
```

The root Sites application is the review and delivery surface. Its school
records are illustrative and are not represented as connected Laravel
production data.
