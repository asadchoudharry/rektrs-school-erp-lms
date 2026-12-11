# Phase 3 acceptance register

**Fresh SaaS scope (4 October 2026):** Historical student/related-data migration is excluded from the current app. This register records optional source tooling, not an active release prerequisite. Accept native new enrollment/lifecycle with fresh tenant and newly created fixtures instead. No old institution data has been imported.


Last updated: 3 October 2026. Checkpoint 70 canonical runtime and live Dokploy marker/health smoke passed; capability-specific external gates below remain separate.

| Capability | Source | Interactive product | Executable acceptance |
| --- | --- | --- | --- |
| Academic session context | Complete institution-scoped read API | Connected live/rehearsal-aware structure screen | Pending PHP/PostgreSQL |
| Programs, classes and sections | Complete schema/models/read API with capacities and active counts | Connected structure hierarchy and capacity view | Pending migration execution |
| Subjects and offerings | Complete schema/models | Readiness surface | Pending APIs and runtime |
| Household and guardian normalization | Complete | Student profile context | Pending encrypted-cast and duplicate tests |
| Student enrollment | Durable exact-replay receipt; absent-key, guardian, learner and roll advisory serialization; server student/household numbers; tenant/institution/campus/session locks; fail-closed legacy keys; shared admission-conversion learner identity; strict API/TypeScript/Dart parity | Exact replay · server numbers readiness state | Pending PostgreSQL/Pest/RLS and cross-path concurrency attacks |
| Annual promotion | Shared durable exact-command receipt; absent-key and student advisory serialization; explicit current-enrollment ID/version precondition; institution/campus/session/section/date/roll locks; atomic close/new enrollment/event/audit | Connected command form selects a different valid session and reloads server state | PostgreSQL feature specification committed; pending real replay-drift, stale-tab, duplicate-roll and concurrent-different-key execution |
| Transfer, withdrawal, graduation, re-admission | Same exact-command receipt and serialization boundary; meaningful target enforcement; withdrawn-only re-admission; terminal graduation; immutable enrollment/event/audit history | Connected command forms execute all four transitions and expose exact version preconditions | PostgreSQL feature specification committed; pending real RLS, cross-campus, same-student concurrency and rollback execution |
| Student and guardian portal identity | Forced-RLS one-user/one-principal link, exact replay, tenant membership and institution/student/guardian scope checks, immutable audit | Signed-in role view returns only the linked learner or guardian-authorized learners | Pending PostgreSQL/Pest/RLS and authenticated student/guardian session execution |
| Legacy ID mapping | Complete schema/strategy plus privacy-safe SQL projection, deterministic target mapping-plan compiler, governed academic-structure executor and restricted PII bundle sealer | Reconciliation ledger; source/projection/mapping/plan/bundle checksums; atomic structure chunk 1; fail-closed direct-identifier package validation | Privileged PostgreSQL executor passed canonical runtime with independent stable-actor approval, encryption, atomic chunks, rollback/isolation and exact replay; checkpoint 70 live smoke passed; approved full import/reconciliation and restore remain pending |
| Deterministic reconciliation and review queues | Real-schema-aware tool/schema/API with class-section joins and table-scoped legacy identities | Sample run: 11 checks, 3 blockers routed to review | Pending approved production-shaped rehearsal |
| TypeScript and Flutter/Dart API clients | Source complete | Contract readiness visible | Pending live API and device tests |
| Production reconciliation | Rules and executable tool complete | Blockers visible | Approved sanitized database required |

Phase 3 is **in progress**. “Source complete” means the migration, models,
actions, requests, resources, routes, contracts, generated client snapshots and
test specifications exist.
It is not “complete” until the executable and reconciliation columns pass.

