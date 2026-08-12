# Operations runbook

## Severity

- SEV-1: suspected tenant data exposure, authentication bypass, material data
  corruption or full production outage.
- SEV-2: major module unavailable, queue backlog threatening deadlines, payment
  or attendance processing impaired.
- SEV-3: localized degradation with a documented workaround.

## First response

1. Acknowledge and assign an incident commander.
2. Preserve evidence; record UTC timestamps and affected tenants without placing
   personal data in the incident channel.
3. Stop unsafe writes or isolate the affected integration.
4. Check release health, database saturation, queue age, object storage and
   provider status.
5. Roll back only when the previous release and schema are compatible.
6. Communicate a bounded impact statement and the next update time.

## Tenant-isolation alarm

Treat every credible cross-tenant signal as SEV-1. Disable the affected path,
rotate compromised credentials, preserve access logs, involve privacy/legal
owners and follow `docs/security/INCIDENT_RESPONSE.md`.

## Queue backlog

Measure oldest job age by queue and tenant, pause poison jobs, scale consumers,
and replay only idempotent work. Never clear a queue without exporting failed
payload identifiers and obtaining the module owner's approval.

## Database pressure

Capture slow queries and lock waits, shed non-critical reports, stop expensive
migrations, and scale only after identifying the constraint. Never terminate an
unknown transaction solely to reduce a dashboard metric.

## Closeout

Verify customer recovery, reconcile affected records, file corrective actions
with owners/dates and publish a blameless post-incident review.
