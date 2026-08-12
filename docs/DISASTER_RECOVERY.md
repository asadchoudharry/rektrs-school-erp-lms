# Disaster recovery

## Target posture

The initial target is a warm recovery environment in a separate failure domain.
Final RTO/RPO commitments require measured backup and restore drills and are not
yet contractual.

## Invocation

Disaster recovery is invoked for sustained regional loss, unrecoverable primary
data-plane failure or a security event requiring a clean environment. The
incident commander authorizes invocation and names data, application and
communications leads.

## Recovery order

1. Establish trusted identity, secrets and network controls.
2. Restore database and object storage to the selected recovery point.
3. Validate tenant boundaries and reconciliation totals.
4. Start cache, queues and application services with outbound notifications
   suppressed.
5. Run smoke, contract and integrity checks.
6. Re-enable integrations one at a time and communicate recovery.

Failback follows the same change-control and reconciliation gates as failover.
