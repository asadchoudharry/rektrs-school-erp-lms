# Smart School/Waveor → governed platform entitlements map

| Legacy source | Target record | Migration rule |
| --- | --- | --- |
| Smart School package/module enablement | `entitlement_policy_versions` + `feature_entitlements` | Map only recognized capability keys; publish a checksummed plan policy before tenant projection |
| Package limits and app API limits | Policy `quota_limits` | Convert to named positive integer meters; never trust a client-provided limit |
| One-off customer enablement | `tenant_entitlement_override_requests` | Require reason, expected version, expiry and separate approval; do not rewrite plan history |
| Existing usage totals | `tenant_usage_meter_events` | Import only bounded windows with hashed event identity, exact aggregate sequence and source checksum |
| Beta access lists | `tenant_feature_control_requests` rollout | Replace direct identities with deterministic pseudonymous cohort rules and basis-point allocation |
| Emergency module disable | `tenant_feature_control_requests` kill switch | Import no active switch; create a fresh dual-approved, expiring zero-allocation control |
| Access logs | `tenant_entitlement_evaluation_receipts` | Preserve only pseudonymous subject hash, reason, version, result and checksum |
| Migration totals | `entitlement_reconciliation_runs` | Record exact policy, override, usage, control and evaluation counts plus blockers |

## Do not migrate

- direct user, learner, guardian or staff identity in a rollout list;
- raw tokens, passwords, API keys, webhook payloads or secret material;
- permanent customer-specific overrides without contract and expiry evidence;
- floating-point quota values, mutable cumulative counters or client-computed
  access decisions;
- self-approved policy, override, rollout or kill-switch evidence; or
- an active legacy emergency flag without a new bounded approval.

The included 30-row fixture is sanitized deterministic evidence and is **not
ready for production**. Production migration requires approved source data,
executable PostgreSQL/RLS, concurrent meter tests, runtime enforcement and
authenticated sign-off.
