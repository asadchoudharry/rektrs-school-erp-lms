# Integration Control Center migration map

| Legacy / source concern | Governed target | Required invariant |
| --- | --- | --- |
| Module-level provider settings | `tenant_integration_profiles` | Immutable version, hashed origin, capability allowlist and separate activation approval |
| API keys and provider credentials | `tenant_integration_secret_references` | Secret-manager reference only, monotonic rotation and request/approval separation |
| API users and background credentials | `tenant_integration_service_accounts` | Pseudonymous subject, least-privilege scopes, rate limit and maximum 90-day expiry |
| Provider callbacks | `tenant_integration_webhook_events` | One hashed provider event, exact payload checksum, signature/timestamp trust and quarantine |
| External API calls and retries | `tenant_integration_delivery_attempts` | Deterministic delivery identity, monotonic attempt and five-attempt maximum |
| Connectivity indicators | `tenant_integration_health_checks` | Server-owned probe evidence that expires within 15 minutes |
| Provider quota counters | `tenant_integration_rate_limit_windows` | Atomic tenant/profile/subject/operation window without client-owned consumption |
| Provider inventory vs evidence | `tenant_integration_reconciliations` | Exact profile, secret-reference, account, event, attempt and health totals |
| Integration history | `tenant_integration_audit_receipts` | Pseudonymous actor and immutable evidence checksum |

## Migration sequence

1. Do not migrate raw passwords, API keys, bearer tokens, webhook payloads,
   destination addresses, response bodies or mutable provider status.
2. Inventory providers by tenant, category, environment and capability.
3. Hash endpoint origins and normalize one immutable configuration version per
   provider/environment.
4. Replace credentials with approved secret-manager references and preserve
   only non-reversible fingerprints.
5. Issue bounded service accounts only after scope and expiry review.
6. Load webhook and delivery history only when provider identity, checksum,
   attempt sequence and actor separation can be proved.
7. Reconcile every profile, reference, account, event, attempt, probe and audit
   receipt before enabling workers.
8. Prove rollback and provider-specific disable controls before production
   secrets or network access are authorized.

The sanitized rehearsal remains `ready_for_production: false`.
