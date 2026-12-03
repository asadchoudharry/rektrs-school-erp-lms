# School ERP + LMS

Production rebuild workspace for the authorized Smart School 7.2 migration to
a Laravel 13 modular monolith and a shared Flutter API contract. The
operational school workspace UI is the root Next.js shell wired to the
Laravel API; Inertia carries only the platform/onboarding pages (owner
claim, MFA, school application and review, day-one, initial academics).

## GitHub and Dokploy delivery

This private repository is the source of truth for the staging runtime:

- `main` — stable, approved source baseline;
- `staging` — Dokploy auto-deployment branch for `staging.rektrs.com`;
- `feature/*` — isolated changes that do not deploy automatically.

Dokploy must use `./compose.dokploy.yaml`, route the domain to service
`gateway` on container port `8080`, and keep Isolated Deployment enabled. See
`INSTALL-DOKPLOY.md` for the exact setup, secrets, first-owner bootstrap,
health-check and backup procedure.

## Current evidence-gated state

Verified 2026-12-03 (Lane 1 foundation check): the `staging` branch tip is
`e46c5e2250ceac5c55d8e56e819d9f6a8c581d17` (2026-10-13), unchanged since the
checkpoints 73–75 code landed. The canonical local gate has now executed
end-to-end (PHP 8.5, PostgreSQL, Redis-protocol store): Pint PASS
(763 files), Larastan no errors, and **144 tests / 1,276 assertions —
143 passed, 1 failed** (`FreshSchoolOwnerClaimTest`: a repeated login
attempt returns 429 where the test expects 422; deterministic in
isolation). The repo-reported checkpoint-72 figures (126 tests /
972 assertions) are superseded by this baseline. Production release state
remains **NO-GO**; the external acceptance gates in
`docs/PHASE_STATUS.md` are unchanged by a local gate run.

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

The source/schema and Waveor blockers are cleared. A sanitized production
database, verified legacy runtime, representative outputs and a PHP/Composer/
PostgreSQL delivery runtime remain required for migration and executable
acceptance.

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
