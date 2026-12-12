# A1 R-20 Source-Gate Report

**Branch:** `chatgpt/a1-r20-source-gate`  
**Inspected head:** `dd0df0ceaa10113d390ff1d5c9964790b461b575`  
**Status:** BLOCKED — not ready for verification

## Verified repository state

- The branch ref resolved to the supplied HEAD exactly.
- The current package scripts define the Node suite as `node --test tests/*.test.mjs scripts/acceptance/pilot-execution.test.mjs`, after the verified build.
- The inspected commit's combined status contains a failing Vercel deployment status. It does not provide a green latest-head CI result.
- No push-triggered workflow run was returned for the inspected HEAD.
- The existing `PostgresTenantScope` implementation activates a session setting with `set_config('app.tenant_id', ?, false)` and clears it with an empty value. This source inspection is not PostgreSQL RLS runtime evidence.

## Exact execution blockage

This session has the connected GitHub contents/Git-data API, but no checked-out repository workspace or command-execution bridge to the repository's CI runner. A local clone attempt failed because the execution container cannot resolve `github.com`. The GitHub connection can read and write repository objects, but cannot execute `npm test`, Laravel/Pest, migrations, or PostgreSQL integration tests.

Consequently, the four reported failing Node tests cannot be reproduced or safely fixed from their actual assertion output here. RLS cannot be truthfully marked runtime-verified without executing against PostgreSQL with two tenant identities and checking both cross-tenant reads and writes. A source-only assertion or fabricated test result would not satisfy R-20.

## Required unblock

Provide an execution-capable repository runner/workspace for this branch (or have the supervisor/CI runner publish the exact four Node failure names and stack traces plus PostgreSQL RLS test output). Then:

1. Reproduce and fix all four Node failures.
2. Execute the Node suite and Laravel/Pest suite on the resulting exact HEAD.
3. Run PostgreSQL RLS isolation checks using two tenants, including read/write denial and connection/session cleanup.
4. Push one batched code-and-test commit only to this branch.
5. Confirm latest-head CI is green before reporting READY FOR VERIFICATION.

No test pass, RLS runtime pass, or READY claim is made by this report.
