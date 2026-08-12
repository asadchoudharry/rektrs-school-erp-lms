# Safe Import Center migration map

## Governed sequence

1. Export an approved class/section or domain template from the target system.
2. Preserve target IDs and append only the allowed import columns.
3. Fingerprint the source file and bind it to one template version and mapping
   checksum.
4. Run schema, required-field, duplicate, orphan, relationship and money checks.
5. Produce a checksum-bound error workbook without unrelated tenant records.
6. Resolve every blocker and rerun validation.
7. Obtain approval from an actor other than the batch requester.
8. Import monotonic chunks with a checkpoint before every commit.
9. Reconcile rows, legacy IDs, relationships, money and rejected records.
10. Retain a tested rollback checkpoint and immutable audit receipt.

## Legacy-to-target identity rules

| Legacy evidence | Target evidence | Rule |
| --- | --- | --- |
| Class/section/student ID | Stable migration ledger ID | Never remap silently |
| Fee head/month/arrears | Integer-minor-unit ledger entry | Debit/credit totals must match |
| Attendance/result row | Versioned domain aggregate | Expected version is required |
| Source file | Tenant-scoped fingerprint | Duplicate or conflicting replay fails |
| Rejected row | Error workbook line | Field, reason and correction remain actionable |
| Imported chunk | Checkpoint receipt | Ordinals are contiguous and resumable |
| Import batch | Reconciliation report | Source = target + rejected |
| Rollback | Dual-controlled receipt | Executor and verifier differ |

## Do not migrate

- plaintext passwords, tokens, provider secrets or legacy license keys;
- direct identifiers inside rehearsal evidence;
- unapproved files, templates or mappings;
- rows with unresolved foreign keys or duplicate identities;
- monetary values without exact source control totals;
- executable uploads or files that failed malware scanning; or
- any batch lacking a tested rollback checkpoint.

The included sample is safe for deterministic source testing and **not ready for production**.
