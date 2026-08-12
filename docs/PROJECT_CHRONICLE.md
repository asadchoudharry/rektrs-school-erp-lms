# Project chronicle and decision index

This file is the compact human-readable memory of the School ERP + LMS rebuild.
The structured source of truth is `docs/project-memory.json`; use
`node scripts/project-context.mjs` to retrieve only the active module context.

## 12 August 2026 — PHP 8.4 migration-loader staging hotfix

- The first Dokploy PostgreSQL/Valkey deployment reached Laravel migration
  discovery, created the migration repository table and then failed closed
  before application migrations ran.
- Root cause was `use RuntimeException;` in six global-namespace migration
  files. PHP 8.4 reports that non-compound import as ineffective and Laravel's
  staging error handler promoted the warning to an exception.
- Removed every affected import, changed the throws to explicit
  `\RuntimeException` references and added a regression test across the full
  migration directory.
- Runtime acceptance remains pending until the corrected `staging` image
  redeploys and the complete migration/health evidence passes.

## 12 August 2026 — private GitHub and Dokploy delivery contract

- Established `asadchoudharry/rektrs-school-erp-lms` as the private source of
  truth, with `main` as the stable baseline and `staging` as the Dokploy
  auto-deployment branch.
- Added a Dokploy-native Compose topology: Traefik owns public HTTPS while an
  internal Caddy gateway on port `8080` routes Laravel and Vinext paths.
- Removed host `80`/`443` bindings from the Dokploy path and baked gateway plus
  PostgreSQL initialization files into images so Git auto-deploy does not rely
  on repository bind mounts.
- Added source-quality/runtime GitHub Actions, generated-secret instructions,
  stable named volumes, owner bootstrap, health-check and backup guidance.
- Runtime acceptance remains unverified until the first Dokploy deployment and
  approved staging evidence complete the external gates.

## 12 August 2026 — checkpoint 61 staging installation bundle

- Added a self-hosted Docker staging topology for `staging.rektrs.com` with a
  single HTTPS origin for the Vinext interface and Laravel API.
- Added secret generation, migrations, queue worker, scheduler, persistent
  PostgreSQL/Valkey/file storage, first-owner MFA bootstrap, health and backup
  scripts.
- Connected workspaces can receive the staging API origin at build time; no
  browser-persisted credential or token was introduced.
- Runtime acceptance, approved legacy-data reconciliation, providers/devices,
  security/performance, restore drill and authenticated UAT remain pending.

## Product baseline

- Rebuild Smart School 7.2 as a configurable, multi-institution ERP + LMS while
  preserving authorized source rights, existing business workflows and migration continuity.
- Web stack: React/Vinext delivery surface plus Laravel/PostgreSQL/Valkey platform source;
  Flutter remains the mobile client.
- UI direction: clean role-specific dashboards inspired by the supplied admin,
  teacher, student and tablet references; accessibility, responsive layouts and
  evidence visibility take priority over decorative imitation.
- A hosted interface can demonstrate source-connected behavior, but the backend
  remains NO-GO until real runtime, data, provider/device, UAT and cutover gates pass.

## Governing decisions

1. Feature completeness is six-layered: database, writes, reads, connected UI,
   executable runtime and approved data.
2. Work proceeds in complete module verticals. Test totals and source breadth are
   reported as evidence, never as a completion percentage.
3. Security invariants remain mandatory: tenant/institution scope, forced RLS,
   exact replay, server-owned numbers, concurrency locks, maker-checker and audit.
4. Rehearsal rows are always labelled. Connected mode uses an in-memory bearer
   token and does not persist the operator password or token in browser storage.
5. Existing Smart School folders and production migration conventions are preserved.

## Recent immutable checkpoints

| Version | Delivered source milestone |
| --- | --- |
| 45 | Invoice exact replay and server numbering |
| 46 | Payment/gateway replay integrity and server receipts |
| 47 | Admission exact replay and server application numbers |
| 48 | Atomic admission-to-household/student/enrollment conversion |
| 49 | Direct SIS enrollment exact replay and duplicate locks |
| 50 | Promotion, transfer, withdrawal, graduation and readmission integrity |
| 51 | Six-layer Feature Truth and profile-correction maker-checker |
| 52 | Connected SIS directory plus household/duplicate governance |
| 53 | Connected academic structure, lifecycle commands and student/guardian portals |
| 54 | Compact project index plus connected academic teacher/admin reads and commands |
| 55 | Role-scoped admissions/finance reads plus connected operator and family-account commands |
| 56 | Role-scoped LMS/communications reads plus connected student, guardian and teacher portals |
| 57 | Role-scoped HR/operations reads plus connected operational control screens |
| 58 | Role-scoped family/safety/wellbeing reads plus connected minimum-disclosure care workspace |
| 59 | Staff-scoped analytics/AI/extension reads plus connected minimum-disclosure intelligence workspace |
| 60 | User-owned mobile reads, connected web/Flutter adapters and secure device-session vault |
| 61 | Staff-only release reads, connected cutover-governance workspace and remaining-work scorecard |

## Current program

All nine indexed verticals now expose source-connected read boundaries. The
final release-governance adapter adds seven staff-only views for migration,
assurance, restore, UAT, candidates and cutover state, preserves denied/empty
results without rehearsal fallback and never exposes evidence checksums, actor
hashes, backup references or executable command material. Source-connected
progress is therefore 9/9, while operational acceptance remains 0/9. The next
program is executable production acceptance: finish partial command forms, run
Laravel/PostgreSQL/Valkey, reconcile approved data, bind providers/devices,
prove security/load/accessibility and backup/restore, complete authenticated
role UAT and perform a separately approved VPS cutover.
