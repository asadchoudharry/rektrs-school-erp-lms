# Blueprint check-constraint hotfix status

Date: 12 August 2026

Status before deployment: approved for staging.

Observed staging failure: `Method Illuminate\Database\Schema\Blueprint::check does not exist` while running `2026_07_28_030000_create_admissions_finance.php`.

The hotfix preserves all finance-ledger invariants and replaces unsupported schema-builder calls with PostgreSQL-native CHECK constraints.
