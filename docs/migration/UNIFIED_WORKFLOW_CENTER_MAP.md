# Unified Workflow Center migration map

| Legacy / source concern | Governed target | Required invariant |
| --- | --- | --- |
| Scattered module approval settings | `tenant_workflow_definitions` | Immutable version, checksum, SLA, quorum and separate activation approval |
| Pending module actions | `tenant_workflow_tasks` | One pseudonymous task per tenant/domain/type/source hash |
| Role/user routing | `tenant_workflow_assignments` | At least one active, bounded assignment per task |
| Module approvals/rejections | `tenant_workflow_decisions` | Expected-version write, immutable evidence and requester/approver separation |
| Leave or authority substitution | `tenant_workflow_delegations` | Different requester, approver and delegate within task SLA |
| Overdue reminder/escalation | `tenant_workflow_escalations` | Server-derived SLA expiry and monotonic level |
| Module vs inbox totals | `tenant_workflow_reconciliations` | Exact source, inbox, assignment, decision, terminal and overdue totals |
| Activity history | `tenant_workflow_audit_receipts` | Pseudonymous actor and immutable evidence checksum |

## Migration sequence

1. Do not migrate live action payloads, direct user identifiers, notification
   secrets or mutable approval rows.
2. Normalize and approve one definition version for each source workflow.
3. Hash tenant-scoped source, subject, actor and assignment references.
4. Load open tasks and assignments with frozen expected versions and SLAs.
5. Load decisions, delegations and escalations only when source evidence is
   complete and actor separation can be proved.
6. Reconcile every source task, inbox row, terminal outcome and overdue item.
7. Prove rollback before enabling notification or source-completion workers.

The sanitized rehearsal remains `ready_for_production: false`.
