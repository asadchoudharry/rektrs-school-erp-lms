# Observability

## Signals

- HTTP availability, latency and error rate by route family.
- Queue depth, oldest-job age, retry count and dead-letter rate.
- Database connections, lock waits, replication lag and slow queries.
- Authentication failures, policy denials and tenant-context failures.
- Domain health: attendance finalization, fee posting, notification delivery and
  migration reconciliation.

## Logging rules

Use structured JSON with trace, request, deployment and redacted tenant
identifiers. Do not log passwords, tokens, message bodies, student medical data,
full payment details or raw legacy configuration. Audit logs are append-only and
separate from diagnostic logs.

## Alert quality

Alerts must state the user impact, threshold, runbook and owner. Page on symptoms
that require immediate action; route trends and capacity forecasts to tickets.
Synthetic checks cover sign-in, tenant selection and one read-only critical path.
