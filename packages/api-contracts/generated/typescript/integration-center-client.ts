export type UUID = string;
type Hash = string;

export type IntegrationCenterContext = {
  accessToken: string;
  tenantId: UUID;
};

export class IntegrationCenterClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: IntegrationCenterContext,
  ) {}

  catalog(filters: {
    category?: string;
    environment?: "sandbox" | "production";
    status?: string;
    per_page?: number;
  } = {}) {
    const query = new URLSearchParams(
      Object.entries(filters)
        .filter(([, value]) => value !== undefined)
        .map(([key, value]) => [key, String(value)]),
    );
    return this.request(`/api/v1/platform/integrations/catalog${query.size ? `?${query}` : ""}`);
  }

  stageProfile(input: {
    profile_key: string;
    provider_code: string;
    category: string;
    environment: "sandbox" | "production";
    version: number;
    capability_codes: string[];
    endpoint_origin_hash: Hash;
    configuration_checksum: Hash;
    expires_at?: string | null;
  }) {
    return this.request("/api/v1/platform/integrations/profiles", input);
  }

  approveProfile(profileId: UUID, input: {
    configuration_checksum: Hash;
    approval_evidence_checksum: Hash;
    active_from: string;
  }) {
    return this.request(`/api/v1/platform/integrations/profiles/${profileId}/approval`, input);
  }

  rotateSecretReference(profileId: UUID, input: {
    rotation_key: string;
    secret_reference: string;
    secret_fingerprint_hash: Hash;
    version: number;
    requested_by_hash: Hash;
    rotation_evidence_checksum: Hash;
    activated_at: string;
    expires_at: string;
  }) {
    return this.request(`/api/v1/platform/integrations/profiles/${profileId}/secret-rotations`, input);
  }

  issueServiceAccount(input: {
    account_key: string;
    profile_id: UUID;
    subject_reference_hash: Hash;
    scope_codes: string[];
    credential_fingerprint_hash: Hash;
    credential_secret_reference: string;
    rate_limit_per_minute: number;
    requested_by_hash: Hash;
    issued_at: string;
    expires_at: string;
  }) {
    return this.request("/api/v1/platform/integrations/service-accounts", input);
  }

  ingestWebhook(input: {
    profile_id: UUID;
    provider_event_id: string;
    event_type: string;
    payload_checksum: Hash;
    signature_fingerprint_hash: Hash;
    signature_valid: boolean;
    timestamp_fresh: boolean;
    quarantine_reason_code?: string | null;
    provider_occurred_at: string;
  }) {
    return this.request("/api/v1/platform/integrations/webhook-events", input);
  }

  releaseWebhook(eventId: UUID, input: {
    received_by_hash: Hash;
    payload_checksum: Hash;
    release_evidence_checksum: Hash;
    released_at: string;
  }) {
    return this.request(`/api/v1/platform/integrations/webhook-events/${eventId}/release`, input);
  }

  recordDeliveryAttempt(input: {
    delivery_key: string;
    profile_id: UUID;
    subject_reference_hash: Hash;
    operation_code: string;
    request_checksum: Hash;
    attempt_number: number;
    rate_limit_per_minute: number;
    status: "succeeded" | "failed" | "retry_scheduled" | "dead_lettered";
    response_status_code?: number | null;
    response_fingerprint_hash?: Hash | null;
    failure_code?: string | null;
    attempted_at: string;
    next_retry_at?: string | null;
  }) {
    return this.request("/api/v1/platform/integrations/delivery-attempts", input);
  }

  recordHealthCheck(input: {
    probe_key: string;
    profile_id: UUID;
    probe_type: "authentication" | "connectivity" | "capability" | "webhook_roundtrip";
    result: "healthy" | "degraded" | "unavailable";
    latency_ms?: number | null;
    evidence_checksum: Hash;
    checked_at: string;
    expires_at: string;
  }) {
    return this.request("/api/v1/platform/integrations/health-checks", input);
  }

  reconcile(input: {
    run_key: string;
    profile_count: number;
    active_profile_count: number;
    secret_reference_count: number;
    service_account_count: number;
    webhook_event_count: number;
    delivery_attempt_count: number;
    health_check_count: number;
    control_count: number;
    passed_control_count: number;
    blocking_item_count: number;
    profile_control_checksum: Hash;
    event_control_checksum: Hash;
    delivery_control_checksum: Hash;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("/api/v1/platform/integrations/reconciliations", input);
  }

  private async request(path: string, body?: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method: body === undefined ? "GET" : "POST",
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`Integration Center request failed with ${response.status}`);

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
