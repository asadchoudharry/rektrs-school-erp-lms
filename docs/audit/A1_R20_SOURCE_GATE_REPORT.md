# A1 R-20 Source-Gate Report

**Branch:** `chatgpt/a1-r20-source-gate`  
**Base inspected:** `473fcf7e0dfd96ac9e0dcf48920e1e65d4b11108`  
**Status:** BLOCKED — not ready for verification

## Confirmed connected-runner evidence

The connected GitHub route was used to inspect PR #84 and its Actions runs. This bypasses the local clone/DNS limitation for remote evidence retrieval.

### Source quality

- Run: [48739422206](https://github.com/asadchoudharry/rektrs-school-erp-lms/actions/runs/48739422206)
- PR head recorded by GitHub: `473fcf7e0dfd96ac9e0dcf48920e1e65d4b11108` (the workflow run's synthetic merge SHA is `96642ccde9f564dbd9dcc27b15627b03852dc7e5`).
- `npm ci`: PASS.
- `npm run lint`: PASS (warnings only).
- `npm test`: FAIL, 610 tests total, 606 passed, 4 failed.
- The four failures in that run are:
  1. `tests/analytics-ai-extensions-slice.test.mjs:134` — OpenAI adapter moderation/Responses strict-schema contract assertion.
  2. `tests/analytics-ai-extensions-slice.test.mjs:185` — promotion suite injection/poisoning/multilingual/cost/drift assertion.
  3. `tests/mobile-connected-vertical.test.mjs:50` — Laravel/OpenAPI/TypeScript/Dart response count mismatch (actual 521, expected 408).
  4. `tests/school-lms-communications-shared-session.test.mjs:72` — consent evidence assertion expects the phrase “raw destinations were never entered”.
- These are the failures visible in the retrieved GitHub Actions log. They do **not** match the supervisor's labels `a1-document-inventory:32`, `a1-source-manifest:46/:61`, and `acceptance-auditor:27`.

### Platform runtime / PostgreSQL

- Run: [48739422201](https://github.com/asadchoudharry/rektrs-school-erp-lms/actions/runs/48739422201)
- The Docker/PostgreSQL runtime acceptance command completed successfully.
- The subsequent evidence promotion step failed with: `Runtime evidence rejected: RLS inventory does not enumerate the exact tenant-table source manifest`.
- The captured RLS inventory reports forced RLS enabled and one canonical `tenant_isolation` policy per enumerated table. However, because the inventory does not match the migration-derived manifest, the evidence is not accepted and RLS acceptance remains **NOT VERIFIED**.
- PHP style fast workflow passed on the same PR run set. This does not substitute for a green source-quality or platform-runtime result.

## Source inventory / mismatch

At the inspected branch tree, there are no repository paths named `a1-document-inventory`, `a1-source-manifest`, or `acceptance-auditor`. GitHub code search for those exact identifiers returned no matches. The currently present runtime manifest is `scripts/expected-tenant-tables.mjs`; its exact-set comparison is what the runtime evidence verifier rejects.

The supervisor's three labels therefore cannot safely be mapped to file edits from this repository snapshot without the corresponding source/test paths or their exact assertion output. Do not create guessed replacement files or weaken the RLS manifest equality check.

## Execution limitation

Local clone attempt: `git clone https://github.com/asadchoudharry/rektrs-school-erp-lms.git` failed because this container cannot resolve `github.com`. Connected GitHub read access works and exposed the historical PR CI logs, but the connected GitHub MCP route is read/write Git data only; it does not expose a command runner or workflow-dispatch action. GitHub Actions workflow configuration supports manual dispatch, but this route cannot invoke it. Therefore no new test run can be started from this session.

## Exact unblock required

1. Supervisor must provide the source paths or exact contents for `a1-document-inventory`, `a1-source-manifest`, and `acceptance-auditor` if these are external harness files; otherwise provide the current expected test output that identifies their repository paths.
2. Provide a command-execution runner attached to this repository/PR (or dispatch the existing Source quality and Platform runtime workflows on the updated branch head).
3. Reproduce and fix all four current GitHub Actions Node failures above, plus the separately reported A1 harness failures once their source is located.
4. Correct the migration-derived tenant-table manifest so it exactly matches the live PostgreSQL inventory; retain strict equality and canonical forced-RLS policy checks.
5. Execute the full Node suite, Pint, Larastan/PHPStan, Laravel/Pest, PostgreSQL RLS read/write isolation, and evidence verifier on one exact pushed HEAD.
6. Confirm all required latest-head CI checks green before reporting READY FOR VERIFICATION.

No tests have been executed in this chat runtime. No A1 harness fix, Laravel/Pest rerun, or RLS runtime PASS is claimed.
