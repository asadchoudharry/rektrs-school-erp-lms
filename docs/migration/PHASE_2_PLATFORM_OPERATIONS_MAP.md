# Smart School/Waveor → governed platform operations map

| Legacy source | Target record | Migration rule |
| --- | --- | --- |
| Server status and uptime logs | `operations_service_health_snapshots` | Import only bounded aggregate windows; derive SLI, SLO and burn state from the server policy |
| Queue dashboard counters | `operations_queue_health_snapshots` | Preserve exact depth, oldest age, failure/dead-letter count and worker checksum; do not import mutable status labels |
| Support/outage ticket | `operations_incidents` | Convert only reviewed operational incidents into severity, summary code, affected capability keys and checksum evidence |
| Incident notes/history | `operations_incident_events` | Normalize into ordered state transitions; reject free-form identity, raw payload and missing ownership |
| Manual retry or maintenance request | `operations_action_requests` | Require an allowlisted action, hashed target, reason, dry run, rollback, expiry and separate approval |
| Backup log or restore screenshot | `operations_restore_verifications` | Replace screenshots with encrypted-backup reference hash, isolated target hash, exact totals, RPO/RTO and separate verifier |
| Administrator activity log | `operations_audit_receipts` | Preserve bounded event/aggregate identity and before/after/receipt checksums; do not copy raw request bodies |
| Migration totals | `operations_reconciliation_runs` | Record exact service, queue, incident, event, action, restore and audit counts plus blockers |

## Do not migrate

- raw logs, traces, request or webhook bodies, access tokens, passwords, API
  keys, cookies, IP addresses or direct user/contact identifiers;
- a client-computed health, SLO, burn-rate or queue status;
- an incident without a valid ordered timeline and accountable owner;
- arbitrary shell commands, SQL, file paths or provider calls as runbook text;
- an action approved by its requester, missing an expiry, dry run or rollback;
- backup/restore screenshots without exact control totals and dual control; or
- mutable audit rows that cannot be linked to a known aggregate.

The included 36-row fixture is sanitized deterministic evidence and is **not
ready for production**. Production migration requires approved source data,
executable PostgreSQL/RLS, real telemetry and queue providers, a verified
restore, incident exercise and authenticated sign-off.
