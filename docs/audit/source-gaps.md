# Source gaps and remaining evidence gates

## Cleared in this checkpoint

- Complete Smart School 7.2 core application source: **supplied and audited**.
- Smart School install database schema: **supplied and audited**.
- Waveor authorized source archive: **supplied and audited**.
- Add-on and Flutter/mobile sources: **supplied and audited**.

## Still required for full parity and release acceptance

1. Sanitized production database dump plus uploaded-file manifest. The included
   `database.sql` is an install/seed schema, not production data.
2. A safe runnable legacy environment with representative users and verified
   workflows for calculations, permissions, reports, notifications, and
   gateway behavior.
3. Representative production report/print outputs for pixel/content
   reconciliation.
4. Existing SRS/ERD/issue/test/deployment documents not present in the current
   workspace, if any exist outside the master prompt.
5. A delivery runtime containing PHP 8.3+, Composer, PostgreSQL, Redis, and
   Docker. The current environment contains Node.js only.
6. External GitHub repository access for the phase-by-phase PR workflow.

## Effect

The source/schema blocker is removed. Reversible Laravel 13 schema and first
control-plane source work may proceed. Production data migration, financial and
grade reconciliation, runtime acceptance, and any claim that backend phases are
complete remain gated by the items above.
