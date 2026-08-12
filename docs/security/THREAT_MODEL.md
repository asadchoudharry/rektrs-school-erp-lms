# Threat model

## Highest-risk assets

Student records, guardian/custody links, grades, attendance, financial ledgers, payment events, health/safeguarding records, biometric adapters, credentials, exports, and tenant knowledge bases.

## Trust boundaries

Browser/mobile client → edge/web → Laravel application → database/cache/queue/storage/search/realtime/AI/provider adapters. Tenant, campus, role, child, course, and record scope cross every boundary explicitly.

## Priority threats and controls

| Threat | Required controls | Verification |
| --- | --- | --- |
| Cross-tenant access | Fail-closed tenant context, policies, scoped repositories, RLS defense, namespaced cache/storage/search/realtime/AI | Adversarial tests at every boundary |
| Authorization bypass/IDOR | Command/query policies, contextual ABAC, opaque IDs, field/row authorization | Negative API and browser tests |
| Payment/ledger tampering | Immutable ledger, idempotency, signed webhooks, maker-checker, reconciliation | Invariant, replay, and settlement tests |
| Grade/attendance manipulation | State machine, approval, optimistic locking, audit history | Role, conflict, reopen, and correction tests |
| Upload attack | Size/type/MIME validation, quarantine, malware scan, image re-encoding, signed access | Malicious corpus tests |
| Prompt injection/data exfiltration | Tenant-isolated retrieval, tool allowlists, citation checks, redaction, approval | Injection and cross-tenant eval suite |
| Support impersonation abuse | Reason, policy/consent, time limit, visible banner, immutable log | End-to-end impersonation tests |
| Queue/Octane context leak | Explicit context envelope and reset | Concurrency and worker-reuse tests |

Threat modeling is updated for each high-risk vertical slice.
