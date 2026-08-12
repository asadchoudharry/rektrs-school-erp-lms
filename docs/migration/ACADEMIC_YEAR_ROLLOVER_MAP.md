# Academic Year Rollover migration map

Last updated: 30 July 2026.

| Legacy source | Governed target | Required control |
| --- | --- | --- |
| Session and class setup | `tenant_academic_year_rollover_plans` | Distinct sessions, target structure checksum, exact scope and rollback checkpoint |
| Final exam/result state | `tenant_academic_year_rollover_readiness` | Locked results equal expected results; zero mutable blockers |
| Promotion records | `tenant_academic_year_rollover_decisions` | One pseudonymous, sequenced decision per learner |
| Manual promotion approval | `tenant_academic_year_rollover_approvals` | Complete decision-set checksum and separate approver |
| Promotion batches | `tenant_academic_year_rollover_chunks` | Monotonic chunk, exact row classification, balanced ledger and receipt chain |
| Student/fee/operations totals | `tenant_academic_year_rollover_reconciliations` | Source equals target; debit equals credit; all controls pass |
| Manual restoration | `tenant_academic_year_rollover_rollbacks` | Original checkpoint, exact restore totals and separate verifier |
| Activity history | `tenant_academic_year_rollover_audit_receipts` | Pseudonymous actor and immutable evidence checksum |

## Do not migrate

- Direct learner names, emails, phone numbers, CNICs or passwords.
- Promotion decisions without a stable source learner mapping.
- Floating-point balances or mutable carry-forward totals.
- Result states that are not locked and approved.
- Duplicate decisions, skipped sequences or manually edited execution chunks.
- Rollback claims without a restored control total and separate verification.

The included fixture remains `ready_for_production: false`.
