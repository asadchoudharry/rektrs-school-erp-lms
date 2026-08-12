export type UUID = string;

export type PlatformEntitlementContext = {
  accessToken: string;
  tenantId?: UUID | null;
};

export class PlatformEntitlementsClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformEntitlementContext,
  ) {}

  stageEntitlementPolicy(planId: UUID, input: {
    policy_key: string;
    features: Array<{ feature_key: string; enabled: boolean }>;
    quota_limits: Record<string, number>;
    effective_at?: string | null;
  }) {
    return this.request("POST", `/api/v1/platform/entitlements/plans/${planId}/policies`, input);
  }

  approveEntitlementPolicy(versionId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/entitlements/policy-versions/${versionId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  requestTenantOverride(tenantId: UUID, input: {
    request_key: string;
    feature_key: string;
    desired_enabled: boolean;
    desired_limits: Record<string, number>;
    reason_code: "contract" | "pilot" | "accessibility" | "migration" | "service_recovery";
    expected_entitlement_version: number;
    expires_at: string;
  }) {
    return this.request(
      "POST",
      `/api/v1/platform/entitlements/tenants/${tenantId}/overrides`,
      input,
    );
  }

  approveTenantOverride(overrideId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/entitlements/overrides/${overrideId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordUsageEvent(input: {
    event_key: string;
    feature_key: string;
    meter_key: string;
    quantity: number;
    source_checksum: string;
    window_starts_at: string;
    window_ends_at: string;
    observed_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/entitlements/usage-events", input);
  }

  requestFeatureControl(input: {
    request_key: string;
    feature_key: string;
    control_type: "rollout" | "kill_switch";
    desired_state: "enabled" | "disabled";
    allocation_basis_points: number;
    cohort_rule_checksum: string;
    evidence_checksum: string;
    effective_at: string;
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/entitlements/controls", input);
  }

  approveFeatureControl(controlId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/entitlements/controls/${controlId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordEntitlementReconciliation(input: {
    run_key: string;
    source_system: string;
    source_checksum: string;
    source_row_count: number;
    target_row_count: number;
    policy_count: number;
    override_count: number;
    usage_event_count: number;
    control_count: number;
    evaluation_count: number;
    blocking_item_count: number;
    report_checksum: string;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/entitlements/reconciliations", input);
  }

  private async request(method: "POST", path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        ...(this.context.tenantId ? { "x-tenant-id": this.context.tenantId } : {}),
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      throw new Error(`Platform entitlement request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
