export type UUID = string;

export type PlatformOperationsContext = {
  accessToken: string;
  tenantId: UUID;
};

type Hash = string;

export class PlatformOperationsClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformOperationsContext,
  ) {}

  recordServiceHealth(input: {
    observation_key: string;
    service_key: "web_application" | "core_api" | "background_jobs" | "realtime_gateway" | "object_storage";
    region_key: string;
    request_count: number;
    success_count: number;
    p95_latency_ms: number;
    source_checksum: Hash;
    window_starts_at: string;
    window_ends_at: string;
    observed_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/service-health", input);
  }

  recordQueueHealth(input: {
    observation_key: string;
    queue_key: "critical" | "default" | "reports" | "communications";
    queue_depth: number;
    oldest_age_seconds: number;
    failed_count: number;
    dead_letter_count: number;
    worker_set_checksum: Hash;
    source_checksum: Hash;
    observed_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/queue-health", input);
  }

  openPlatformIncident(input: {
    incident_key: string;
    severity: "sev1" | "sev2" | "sev3" | "sev4";
    summary_code: string;
    affected_capability_keys: string[];
    symptom_checksum: Hash;
    started_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/incidents", input);
  }

  transitionPlatformIncident(incidentId: UUID, input: {
    event_key: string;
    transition: "acknowledge" | "mitigate" | "resolve";
    evidence_checksum: Hash;
    resolution_checksum?: Hash | null;
    postmortem_due_at?: string | null;
    occurred_at: string;
  }) {
    return this.request(
      "POST",
      `/api/v1/platform/operations/incidents/${incidentId}/transitions`,
      input,
    );
  }

  requestOperationalRunbook(input: {
    request_key: string;
    action_type: "queue_replay" | "webhook_replay" | "cache_purge" | "tenant_restore" | "maintenance_mode";
    resource_reference: string;
    reason_code: "incident_response" | "provider_recovery" | "data_repair" | "capacity_recovery" | "planned_maintenance";
    dry_run_checksum: Hash;
    rollback_plan_checksum: Hash;
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/runbook-requests", input);
  }

  approveOperationalRunbook(requestId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/operations/runbook-requests/${requestId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordRestoreVerification(input: {
    verification_key: string;
    backup_reference: string;
    restore_environment_reference: string;
    source_row_count: number;
    restored_row_count: number;
    measured_rpo_seconds: number;
    measured_rto_seconds: number;
    control_totals_match: boolean;
    executed_by_hash: Hash;
    control_totals_checksum: Hash;
    evidence_checksum: Hash;
    restored_at: string;
    verified_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/restore-verifications", input);
  }

  recordOperationsReconciliation(input: {
    run_key: string;
    source_system: string;
    source_checksum: Hash;
    source_row_count: number;
    target_row_count: number;
    service_snapshot_count: number;
    queue_snapshot_count: number;
    incident_count: number;
    incident_event_count: number;
    action_request_count: number;
    restore_verification_count: number;
    audit_receipt_count: number;
    blocking_item_count: number;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/operations/reconciliations", input);
  }

  private async request(method: "POST", path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      throw new Error(`Platform operations request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
