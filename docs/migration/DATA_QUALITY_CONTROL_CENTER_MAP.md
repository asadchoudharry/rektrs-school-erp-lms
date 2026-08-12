# Data Quality Control Center migration map

## Legacy evidence to governed target

| Legacy source | Governed target | Required proof |
| --- | --- | --- |
| Student, guardian and relationship tables | Versioned SIS identity contract and rules | Stable pseudonymous keys, duplicate review and relationship totals |
| Class, section and enrollment tables | Enrollment/result contract | Active-session references and one valid enrollment path |
| Exam, mark and grade tables | Result integrity rules | Range, grade-scale, publication and enrollment linkage |
| Fee master, deposits, receipts and arrears | Finance ledger contract | Debit/credit balance, receipt sequence and allocation totals |
| Transport, hostel, library and inventory links | Operational integrity rules | Active assignments, custody and orphan detection |
| Existing import error output | Steward-owned exception queue | Source row reference hash, evidence checksum and disposition |

## Migration sequence

1. Freeze an approved source snapshot and record its checksum.
2. Stage the dataset contract using non-secret schema and mapping evidence.
3. Obtain independent contract approval.
4. Register immutable quality rules and confirm complete rule coverage.
5. Execute a read-only profiling run against the frozen snapshot.
6. Reconcile balanced rule results and create pseudonymous exception records.
7. Review duplicate clusters without changing source data.
8. Stage remediation with impact preview and rollback checkpoint.
9. Obtain a different authorized approver, execute bounded actions and retain
   before/after receipts.
10. Run the 20-control reconciliation and obtain authenticated owner sign-off.

## Prohibited inputs and claims

- Do not migrate raw passwords, API keys, provider tokens, plaintext personal
  identifiers or unapproved uploaded files.
- Do not use a duplicate score as an automatic merge decision.
- Do not update production records from the review interface.
- Do not mark any rehearsal `ready_for_production: true` until runtime, RLS,
  concurrency, rollback and production-data approvals pass.
