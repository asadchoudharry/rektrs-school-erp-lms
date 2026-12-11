# Approved fix

The three ledger rules remain enforced:

- `debit_minor >= 0`
- `credit_minor >= 0`
- exactly one side is non-zero

For PostgreSQL, the migration now adds named CHECK constraints with `DB::statement()` after `finance_ledger_entries` is created. No ledger invariant is removed or weakened.
