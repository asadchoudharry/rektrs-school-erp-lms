# Feature delivery and project truth

## Vertical-slice workflow

1. Run/read the compact module context from `docs/project-memory.json` / `scripts/project-context.mjs`.
2. Inspect the current owner action/model/controller/UI rather than starting a parallel implementation.
3. Define acceptance behavior and invariants.
4. Map affected database, authorization, API, client and UI boundaries.
5. Implement the smallest coherent change.
6. Add focused regression tests for the failure mode and adjacent state/replay/authorization paths.
7. Run targeted tests.
8. Run source-quality and canonical platform-runtime gates when applicable.
9. Perform a principal diff review.
10. Update the same checkpoint's truth artifacts and assertions.

## Contract synchronization

When an API shape/operation changes, inspect and update as required:

- Laravel request/resource/controller/route;
- OpenAPI source;
- generated TypeScript client;
- generated Dart client;
- connected web runtime/adapter;
- Flutter adapter if affected;
- tests that enforce contract alignment.

Do not hand-maintain a generated client differently from its authoritative contract.

## Project-truth checkpoint rules

Behavior changes should keep these aligned:

- `docs/project-memory.json`;
- `docs/PROJECT_CHRONICLE.md`;
- `docs/FEATURE_COMPLETION_AUDIT.md`;
- affected phase acceptance register;
- source tests that deliberately assert project truth.

A checkpoint may say a repository gate passed only after the specific head/merged behavior has direct evidence. Live staging, approved data and UAT are separate claims.

## Anti-drift rules

- Do not create a second login/session flow for a module already integrated into the shared School session.
- Do not create parallel source-of-truth tables when an existing bounded model owns the state.
- Do not add a second runtime CI definition that competes with `.github/workflows/platform-runtime.yml`.
- Do not broaden a partial module's completion label to `complete` because one hardening test passed.
- Do not let documentation changes overwrite newer checkpoint facts from another merged vertical; rebuild on current `staging` if shared truth files diverge.

## Testing language

Report explicitly:

- **Verified:** checks actually executed and passed.
- **Reviewed but not executed:** plans/config inspected only.
- **Not verified:** live providers, devices, Dokploy origin, approved data, backup/restore or UAT when direct evidence is absent.
