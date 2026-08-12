# ADR-0004: Test and coverage policy

- Status: Accepted
- Date: 27 July 2026

## Decision

Coverage is risk-based, not a single vanity percentage.

- Tenancy, authorization, money, ledger, payments, grading, attendance, migration, and approval transitions require exhaustive branch/invariant coverage.
- Other bounded contexts start at 85% statement and branch coverage, adjusted only by reviewed ADR.
- Required tests may not be silently skipped or quarantined.
- A defect is closed only with a regression test or a documented reason a test is impossible.

## Gates

Pest/PHPUnit, Larastan/PHPStan, Pint, architecture tests, strict TypeScript, ESLint, component tests, Playwright, axe, API compatibility, migration reconciliation, load tests, security scans, Flutter analyzer/tests, and restore rehearsal are release gates according to phase.
