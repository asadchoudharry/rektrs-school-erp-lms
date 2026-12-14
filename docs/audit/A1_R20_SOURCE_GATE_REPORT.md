# A1 R-20 Source-Gate Report

**Branch:** `chatgpt/a1-r20-source-gate`  
**Verified branch HEAD:** `e6bfa29cf7389ae013fdc4b704aae6c0115fd189`  
**Status:** BLOCKED — not ready for verification

## Continuation verification (2026-12-15)

- The connected GitHub branch endpoint confirms that the requested branch exists and its exact HEAD is `e6bfa29cf7389ae013fdc4b704aae6c0115fd189`.
- The supplied tip matches exactly. Its parent is `5385754ac082bfd894468e53fe1cea7b082feac6`.
- The tip adds the Node regression asserting that inline `Schema::create` loops enumerate the question-bank, sports and digital-ID print-batch tenant tables.
- The current tree contains `scripts/expected-tenant-tables.mjs`, `tests/expected-tenant-tables.test.mjs`, and `apps/platform/tests/Unit/AcceptanceSourceQualityRegressionTest.php`.
- Current project engineering rules were inspected in `AGENTS.md`, the engineering skill, tenant-data-safety and delivery-and-truth references, and `docs/project-memory.json`. Fresh SaaS remains mandatory; no legacy Smart School import is permitted. Forced RLS and exact migration-derived tenant-table inventory must remain fail-closed.
- The repository's authoritative source gate is root lint/build/tests plus the canonical Laravel/PostgreSQL/Valkey runtime acceptance and evidence verifier. Do not replace or weaken these gates.

## Historical evidence (not current-head evidence)

The earlier report below records a Source Quality run at PR head `473fcf7e0dfd96ac9e0dcf48920e1e65d4b11108` and a Platform Runtime run for that historical PR. Those results are not evidence for current HEAD `e6bfa29cf7389ae013fdc4b704aae6c0115fd189`.

Historical Source Quality findings:
- `npm ci` passed and `npm run lint` passed with warnings.
- `npm test` failed with four Node tests: two assertions in `analytics-ai-extensions-slice.test.mjs`, the response-count assertion in `mobile-connected-vertical.test.mjs`, and the consent evidence assertion in `school-lms-communications-shared-session.test.mjs`.
- Historical Platform Runtime ran Docker/PostgreSQL but evidence promotion rejected the RLS inventory because it did not exactly enumerate the migration-derived tenant-table manifest.
- These historical results must be reproduced on the exact current head before they can be used to characterize current status.

## Exact execution blockage

1. The container-backed execution service returned `ClientError` for both a basic runtime inspection and the requested repository clone. Therefore no local shell, Node, PHP, Composer, Pint, PHPUnit/Pest, or PostgreSQL commands could be executed in this turn.
2. The connected GitHub route successfully read repository metadata, branch refs, commits, trees and file contents, but it does not expose a shell/command runner or a workflow-dispatch operation. No current-head workflow run exists in the connected commit-run lookup.
3. The historical report identifies external harness labels `a1-document-inventory`, `a1-source-manifest`, and `acceptance-auditor`, but the current repository tree contains no paths with those names. Guessing their implementation or weakening the manifest equality check would be unsafe.
4. A direct test result for the exact current HEAD cannot be truthfully claimed from source inspection alone.

## Required supervisor unblock

Provide an execution-capable repository runner attached to this branch (or dispatch the existing Source Quality and Platform Runtime workflows against exact HEAD `e6bfa29cf7389ae013fdc4b704aae6c0115fd189`) and provide the exact source paths/assertion output for the three external A1 harness labels if they are outside this repository.

Then, on the same exact head:
- run the full root source gate (dependency install, lint, build, and all Node tests);
- run Laravel Pint and the complete Laravel/Pest suite;
- run the canonical Docker/PostgreSQL/Valkey runtime acceptance and evidence verifier;
- fix any reproduced failures without weakening forced-RLS exact-set validation;
- rerun every affected gate and the full applicable gate;
- push the completed code and tests to this branch only.

No tests were executed in this continuation. No current-head Source Quality, Pint, Laravel/Pest, PostgreSQL RLS, or evidence-verifier PASS is claimed. This report is a truthful blocker record, not a delivery or READY declaration.
