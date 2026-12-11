# Slice 2

Self-service registration, plan seeding, production claim route and activation receipt connected. Tests use example.com and placeholder credentials. Sync dispatch is exercised by the authored Pest test; actual Redis worker and mail provider acceptance remain pending. No legacy import. Runtime execution not yet evidenced.

## Cycle 160 reconciliation (2026-12-08)

Canonical implementation on staging bddc423 supersedes the earlier audit terminology. The automatic approval mode is `self_service_server_preflight` in the audit event and approval evidence checksum; do not rename existing evidence to `self_service_auto`. The system identity is initialized by the enabled DatabaseSeeder or resolved lazily on the first scoped SystemActor invocation. No separate bootstrap command is required; the identity cannot authenticate and its three capabilities are scoped to the callback. The configuration uses flat keys in config/onboarding.php: self_service (boolean), plan_codes, region, currency, locale, timezone, system_actor_id and claim_origin. Enable SELF_SERVICE_ONBOARDING only after private mail transport and HTTPS claim origin are configured; run the standard DatabaseSeeder to ensure the starter plan exists. Manual intake remains subject to explicit human approval even when the global switch is enabled. Runtime verification of this reconciliation is pending the canonical gate.
