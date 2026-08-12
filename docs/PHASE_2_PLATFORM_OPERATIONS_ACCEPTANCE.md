# Phase 2 — Platform operations and observability acceptance

Status: **In progress — platform operations and observability source completion slice complete**

## Accepted source boundary

- Health observations retain bounded windows, region and source checksums. The
  server derives availability, error rate, SLO state and error-budget burn from
  an allowlisted service policy; clients cannot supply the target or final
  health state.
- Queue observations preserve depth, oldest age, failure and dead-letter
  counts plus a worker-set checksum. Named server policies derive healthy,
  degraded or blocked state.
- Incidents use a strict open → investigating → monitoring → resolved timeline.
  SEV ownership, immutable events, checksum-locked resolution evidence and a
  postmortem due date remain explicit without retaining raw logs or identities.
- Queue replay, webhook replay, targeted cache purge, isolated tenant restore
  and bounded maintenance mode are the only accepted runbook action types.
  Every request has a hashed resource reference, dry-run checksum, rollback
  checksum, expiry and a separate approval actor.
- Approval means `approved_for_execution`; it never claims a worker executed an
  action. Runtime receipts must be produced separately.
- Restore verification hashes backup and target references, requires separate
  executor and verifier identities, exact row/control totals, and measures RPO
  and RTO against the source policy.
- Eight operations tables use forced PostgreSQL RLS. OpenAPI, Laravel routes,
  TypeScript and Flutter/Dart clients expose the same eight governed commands.
- The deterministic sanitized rehearsal passes **36 rows, 16/16 controls and
  zero blockers** while remaining explicitly not production evidence.

## Runtime gates still required

- Execute the migration on PHP, Composer and PostgreSQL; prove forced RLS for
  health, queue, incident, action, restore, audit and reconciliation paths.
- Bind approved OpenTelemetry collectors, metric stores, Valkey queues,
  dead-letter stores, signed provider webhooks and notification channels.
- Prove server-side SLO calculation, multi-window burn alerts, queue lag,
  worker loss, webhook replay and alert delivery during production-like load.
- Execute each allowlisted runbook in an isolated environment with real dry-run,
  maker-checker, expiry, worker receipt and tested rollback evidence.
- Restore a real encrypted backup into an isolated environment and independently
  verify exact control totals, RPO, RTO, retention and deletion.
- Run a full SEV exercise with incident commander, stakeholder communications,
  status transitions, postmortem and authenticated operations/security approval.
- Reconcile an approved sanitized production operations dataset before enabling
  the control plane for live execution.

The interactive Operations Control Center demonstrates the accepted contract.
It must not be presented as live telemetry, alerting or runbook execution until
the runtime gates above pass.
