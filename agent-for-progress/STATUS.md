# School ERP Progress Status

Updated: 2026-09-28 16:56 PKT
Inspected `staging`: `a64070aec0ae30270fc5aca52bc06dae71a15e85`

## Readiness

**NOT READY FOR HUMAN RELEASE REVIEW**

Current evidence does not satisfy the production-readiness gate:

- GitHub returned no pull-request-triggered Actions runs for the inspected `staging` commit. The existing `Source quality` workflow was subsequently observed on PR #27 and covers root build/lint/tests plus Dokploy Compose validation.
- The only combined status on `staging` is a failing `Vercel` deployment, while the documented non-production path is Dokploy.
- The agent environment could not reach `https://staging.rektrs.com/up` or `/` because its outbound CONNECT tunnel returned HTTP 403, so this run has no current deployment proof.
- Current security-scan, performance-target, backup/restore, and authenticated UAT evidence was not found in the inspected GitHub state.

## Current Improvement

Draft PR [#27](https://github.com/asadchoudharry/rektrs-school-erp-lms/pull/27) adds `.github/workflows/ci.yml` so `staging` pushes and pull requests execute the missing Laravel runtime checks:

- Laravel Pint, PHPStan, and Pest/PHPUnit against PostgreSQL 18.1 and Valkey 9.1.1.

The workflow is bounded by least-privilege permissions, concurrency cancellation, and a job timeout. Its first execution reached `composer test` but failed with 9 RLS-sensitive assertions and 78 missing-`.env` warnings because the initial CI service incorrectly made `school_app` the PostgreSQL superuser. PR #27 now creates a separate non-superuser, non-`BYPASSRLS` application role and seeds `.env` before rerunning the suite.

## Repository Context

- Open PRs #18-#21 and #24-#25 already cover admissions, finance, LMS, and operations runtime hardening; this run did not duplicate those changes.
- `agent-for-progress/STATUS.md` and `agent-for-progress/NEXT_PROMPT.md` returned 404 on `staging`, so this run initializes the progress record set.

## Blockers And Risks

- Corrected platform CI results are pending. The first run failed: `9 failed, 78 warnings, 10 passed (689 assertions)`.
- Vercel is producing a failing status even though Dokploy is the documented deployment path; repository settings/integration ownership needs confirmation.
- Non-production deployment, security, performance, restore, and UAT gates remain unproven.

## Next Action

Inspect the draft PR's first CI run. Use the failing job logs, if any, to make only the smallest CI or source correction needed, then update these records with direct evidence.
