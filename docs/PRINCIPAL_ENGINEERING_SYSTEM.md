# Principal engineering system

Date: 28 September 2026

This document records the first-run principal-engineering model for the Rektrs
School ERP + LMS repository. It complements, but does not replace,
`docs/project-memory.json`, source code, acceptance registers, ADRs or runbooks.

## 1. Project understanding

**Known**

- The product is a production rebuild/migration of authorized Smart School 7.2
  into a multi-tenant School ERP + LMS.
- The backend is a Laravel 13 modular monolith with PostgreSQL tenant ownership
  and forced RLS, Valkey-backed runtime services, queue worker and scheduler.
- The web surface uses React 19 / Next/Vinext; mobile is Flutter.
- OpenAPI plus generated TypeScript/Dart clients are shared integration
  contracts.
- Staging uses Docker Compose through Dokploy; `staging` is the deployment
  branch and `main` is the stable approved source baseline.
- Zero modules are production accepted under the repository's six-layer
  completion rule.

**Unknown / externally gated**

- current live Dokploy origin health and deployed commit until directly observed;
- approved institution/Smart School production-data correctness;
- live provider/device conformance;
- authenticated full-role browser/device UAT;
- current backup/restore proof;
- production cutover approval.

## 2. Architecture and boundary map

| Boundary | Owner/source of truth | Primary risk |
| --- | --- | --- |
| Browser/mobile -> Laravel | Sanctum/session + route/action policies | IDOR, role/context leakage, contract drift |
| Laravel -> PostgreSQL | domain actions/models + forced RLS | cross-tenant access, stale writes, migration drift |
| Request/worker -> tenant scope | `TenantContext` + PostgreSQL scope | context leakage across reused processes |
| Commands -> durable effects | domain action + audit/replay evidence | duplicate money/lifecycle/custody/publication effects |
| Laravel -> Valkey/queues | configured cache/session/queue + workers | duplicate delivery, retry/context leak |
| Backend -> providers | bounded provider adapters | secrets, replay, partial failure, conformance |
| API -> web/mobile clients | OpenAPI + generated clients | version/shape divergence |
| Source -> staging | GitHub checks -> `staging` -> Dokploy | false promotion from CI to live-health claim |
| Staging -> production | runbooks + independent approvals | migration, rollback and data-integrity blast radius |

## 3. Critical invariants and contracts

- Tenant scope is explicit and forced PostgreSQL RLS remains defense in depth.
- The application database role must not be superuser or `BYPASSRLS`.
- Authorization is enforced at server/data boundaries, not by UI visibility.
- Governed approvals preserve maker-checker separation.
- Replayable durable commands fail closed on actor/payload/evidence drift.
- Financial money is integer minor units with explicit currency.
- Posted ledger/payment evidence is append-only; corrections use reversal or
  adjustment evidence.
- API/OpenAPI/generated clients remain synchronized.
- Real school data, dumps, uploaded documents and credentials never enter source.
- Completion claims follow all six layers in `AGENTS.md`.

## 4. Engineering risk assessment

| Risk | Evidence | Priority | Blast radius | Control |
| --- | --- | --- | --- | --- |
| Tenant/RLS regression | forced-RLS runtime verifier and threat model | P0 | entire SaaS | exact RLS inventory + adversarial tests |
| Retry/concurrency duplication | repeated hardening history across finance/LMS/operations | P0 | money, lifecycle, custody, audit | canonical fingerprints, locks, persisted receipts |
| Truth/document drift | source tests intentionally assert checkpoint docs | P0 | engineering decisions/release claims | same-checkpoint truth updates |
| Runtime-definition drift | duplicate CI PRs were previously rejected | P0 | release evidence | one canonical platform-runtime workflow |
| Live deployment evidence gap | project memory still marks Dokploy redeploy/external acceptance pending | P0 | staging/UAT | direct deployed-SHA and health evidence |
| Approved-data gap | completion audit marks approved data required | P1 | functional correctness | sanitized import/reconciliation controls |
| Provider/device gap | acceptance docs list external adapters/fixtures | P1 | communications/mobile/devices | official fixtures + degraded-mode tests |
| Backup/restore gap | Dokploy/runbook requires proved restore | P1 | recovery | isolated restore drill before approved data/UAT |

## 5. Skill Gap Matrix

| Capability | Problem solved | Priority | Decision |
| --- | --- | --- | --- |
| Rektrs project engineering context | prevents architecture/truth rediscovery | P0 | create now |
| Tenant/data/transaction safety | preserves RLS, auth, replay, finance invariants | P0 | reference within foundation skill |
| Vertical feature delivery | prevents isolated source-only slices and contract drift | P0 | reference within foundation skill |
| Deployment/release evidence | separates CI, live staging and production acceptance | P0 | reference within foundation skill |
| UX/design system detail | repeated visual/component conventions | P1 | defer until representative design-system drift appears |
| Provider-specific integration playbooks | live-class, messaging, storage, device differences | P1/P2 | create only when provider implementation begins |
| Approved-data migration/reconciliation | real legacy mapping and controls | P1 | split later if the migration workflow becomes active and large |

## 6. Existing Skill audit

No repository-owned `SKILL.md` existed before this checkpoint. Durable
engineering knowledge was scattered across `AGENTS.md`, project memory, ADRs,
security docs, runbooks and code. Those sources remain authoritative; the new
Skill points to them and does not duplicate their complete content.

## 7. Proposed Skill architecture

Current minimal architecture:

```text
rektrs-school-engineering
|-- project-context
|-- tenant-data-safety
|-- delivery-and-truth
`-- deployment-readiness
```

Keep this as one Skill until repeated use demonstrates that a reference is large
or independent enough to deserve a separate trigger. Avoid role-shaped generic
skills.

## 8. Creation priority

**P0 implemented now**

- `.openai/skills/rektrs-school-engineering/SKILL.md`
- project context reference;
- tenant/data safety reference;
- feature delivery/truth reference;
- deployment/readiness reference.

**P1 next only when evidence justifies**

- approved-data migration/reconciliation capability;
- provider/device conformance capability;
- product UI/design-system capability if cross-workspace drift becomes material.

## 9. Evidence / unknowns

Evidence used for this model includes:

- `AGENTS.md`;
- `README.md`;
- `docs/project-memory.json`;
- `docs/FEATURE_COMPLETION_AUDIT.md`;
- `apps/platform/composer.json`;
- `package.json`;
- `compose.dokploy.yaml`;
- `.github/workflows/platform-runtime.yml`;
- `.github/workflows/source-quality.yml`;
- `scripts/runtime-acceptance.sh`;
- `scripts/verify-runtime-evidence.sh`;
- `INSTALL-DOKPLOY.md`;
- `docs/security/THREAT_MODEL.md`;
- `docs/adr/ADR-0005-ledger-first-school-finance.md`;
- `docs/runbooks/CUTOVER_AND_ROLLBACK.md`.

Do not convert the externally gated unknowns above into facts until direct,
retained evidence exists.
