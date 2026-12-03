# School ERP + LMS working contract

For substantial project work, also load `.openai/skills/rektrs-school-engineering/SKILL.md`; it owns the durable principal-engineering guardrails for tenancy/data safety, vertical delivery, project truth and deployment evidence.\n\nRead `docs/project-memory.json` before planning or editing. It is the compact,
machine-readable source of truth for current scope, completion state, external
gates and the next executable vertical slice.

Use `node scripts/project-context.mjs` for a short project brief. Use
`node scripts/project-context.mjs --module <module-id>` before loading module
source. Read only the files listed for that module plus files directly required
by the change; do not replay the full chat or scan every acceptance document.

## Completion rule

A module is operationally complete only when all six layers are accepted:

1. PostgreSQL schema, constraints, tenant ownership and forced RLS;
2. authorized/idempotent/concurrency-safe write API and audit trail;
3. authorized, filtered, paginated, minimum-disclosure read API;
4. role-based connected UI with loading, empty, validation, conflict and error states;
5. executable Laravel/PostgreSQL/Valkey plus browser/device acceptance; and
6. fresh tenant setup and newly created school-data acceptance. Legacy student and related-data imports are excluded.

Never use test count, schema breadth, contracts, generated clients, rehearsal
screens or hosted deployment alone as a completion claim. Keep external runtime
gates explicit and fail closed.

## Delivery discipline

- Owner deployment instruction (2026-10-13): Do not run or wait for GitHub Actions to merge code. Use local targeted tests and source/build verification when a capable runtime is available; otherwise explicitly record which checks were **not run** and perform a careful bounded review before direct staging promotion. Only Dokploy on the user's VPS is the target; no Vercel. Never equate direct source merge with live smoke, migration completion, security acceptance or production readiness. High-risk migration/auth changes need independent runtime/UAT verification before production.
- Build complete vertical slices, not isolated hardening checkpoints.
- Preserve the existing Laravel, React/Vinext, Flutter, OpenAPI and PostgreSQL architecture.
- Keep production data out of source, fixtures and screenshots.
- Update `docs/project-memory.json`, `docs/PROJECT_CHRONICLE.md`, Feature Truth,
  relevant acceptance docs and tests in the same checkpoint as behavior changes.
- Run targeted tests first, then the complete source/build/artifact gate.
- The main agent is the sole source editor unless the user explicitly requests delegation.



## GitHub Actions minutes discipline

Owner directive (2026-12-03): work so the account's GitHub Actions minutes do
not run out. Actions on this account has failed at scheduling before, and the
local gate below is canonical — CI is a backstop, never the verification loop.

- Batch commits: one task = one commit. Do not push per file or per micro-fix;
  accumulate a task's changes and push once.
- Docs/report-only commits carry `[skip ci]` in the commit message.
- Verification is the local gate (targeted tests, then the complete
  source/build/artifact gate). Never push just to watch CI run, and never
  re-run a workflow as a scratchpad.
- Workflow triggers are path-filtered on purpose: docs-only changes
  (`**.md`, `docs/**`) must not start build/test/smoke workflows, and
  workflows run only for the branches and paths they actually verify. When
  adding a workflow, give it the narrowest trigger that still covers its job;
  do not widen an existing trigger without recording why.
