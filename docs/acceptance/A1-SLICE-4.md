# A1 slice 4 — J18–J21 operations reconciliation

G02 and G06 require signed expected_operations_metrics. The same read-only SQL
runs on the native pilot and recovered database. Payroll is grouped by currency
and stock by unit; all money and summed quantities are decimal integer strings.
Checks cover leave balance/maker-checker, payroll entries vs run totals and
approval, library borrower and loan state/return evidence, stock movement
conservation. Pilot stock must start at zero and enter through receipt movements;
opening balances entered directly are deliberately rejected. This is a dedicated
synthetic pilot constraint, not a change to production inventory semantics.
The stock check verifies final conservation, not chronological movement ordering
(backdated posting is supported). External-member identity, fine ledger settlement,
salary component policy and actual role execution remain external evidence.
No legacy import, API changes, or real UAT claim. Update signed G02/G06 manifests.

Tests: node --test scripts/acceptance/operations.test.mjs; canonical Pest feature
AcceptanceOperationsReconciliationTest.php tests actual SQL, stock drift and
tenant read/write isolation. Runtime execution belongs to supervisor.
