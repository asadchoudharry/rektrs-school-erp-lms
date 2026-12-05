# A1 slice 6 — acceptance journey regression evidence

Base: staging merge `7fb3d05ec6e172359405fba7cabe81c281516ba5`. F1 staff-registration fix is supervisor-confirmed merged as `7c7146f`.

## Automated regression coverage added

- P13: subject and offering creation, audit receipt, invalid section reference returns 422 with no partial offering/audit row.
- P14: invited staff registration creates verified identity and tenant-scoped `pending_mfa` membership with the invited role.
- P17: valid exam setup succeeds; invalid offering returns 422 (not 500) and creates no partial exam/assessment rows.

These are source-level Pest regression tests, not authenticated live-staging executions.

## Journey disposition

| Journey | Disposition | Evidence / limitation |
|---|---|---|
| P13 | REGRESSION_TEST_ADDED; STAGING_RETEST_BLOCKED | F2 subject/offerings endpoints and existing regression tests inspected; new assertions cover creation, audit and governed 422. |
| P14 | REGRESSION_TEST_ADDED; STAGING_RETEST_BLOCKED | F1 merge `7c7146f` confirmed by supervisor; existing F1 test fixture and registration endpoint inspected; new assertion checks verified identity and tenant membership. |
| P15 | STILL_KNOWN_FAIL | F3 finance bootstrap remains HOLD (0 commits), per supervisor instruction. No fix claimed or attempted. |
| P16 | STILL_KNOWN_FAIL | F3 finance bootstrap remains HOLD (0 commits), per supervisor instruction. No fix claimed or attempted. |
| P17 | REGRESSION_TEST_ADDED; STAGING_RETEST_BLOCKED | F2 exam setup endpoint and existing scope tests inspected; new assertions cover successful setup, invalid offering 422, non-500 response and absence of partial records. |

## Exact external blockers

1. Authenticated staging execution unavailable: connected Browser returned `Browser access requires the originating browser context`. No live HTTP/UI/database evidence is claimed.
2. S1 runbook unavailable in inspected repository paths. Staging `docs/acceptance` contains A1-SLICE-1 through A1-SLICE-5; `docs/runbooks` contains CUTOVER_AND_ROLLBACK.md only. Original S1 P13-P17 steps and evidence procedure were not accessible.

Pest, Pint, Larastan and runtime gates were not executed in this chat. This commit adds regression coverage for independent verification; it does not claim final live journey acceptance.
