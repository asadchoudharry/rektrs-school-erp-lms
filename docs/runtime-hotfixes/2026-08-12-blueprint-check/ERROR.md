# Captured runtime error

Failing migration: `2026_07_28_030000_create_admissions_finance.php`.

Failing API: `Illuminate\Database\Schema\Blueprint::check()`.

Failure location: finance ledger table creation, after the unique indexes and before the remaining finance tables.

This checkpoint is scoped only to Blueprint CHECK compatibility; it does not mark the wider runtime acceptance gate complete.
