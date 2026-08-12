export type UUID = string;

export type PlatformOnboardingContext = {
  accessToken: string;
  tenantId: UUID;
};

export type OnboardingStepKey =
  | "organization"
  | "region_locale"
  | "commercial_contract"
  | "owner_identity"
  | "academic_setup"
  | "import_rehearsal"
  | "launch_readiness";

export type RecordOnboardingStepRequest = {
  step_key: OnboardingStepKey;
  evidence_checksum: string;
  template_version?: string | null;
  evidence_summary?: Record<string, unknown> | null;
  completed_at: string;
};

export type CreateImportPlanRequest = {
  import_key: string;
  source_system: "smart_school_7_2" | "csv_template" | "manual_setup";
  template_version: string;
  selected_domains: string[];
  source_checksum: string;
  mapping_checksum: string;
  source_row_count: number;
  target_row_count: number;
  blocking_item_count: number;
  report_checksum: string;
};

export class PlatformOnboardingClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformOnboardingContext,
  ) {}

  recordOnboardingStep(tenantId: UUID, input: RecordOnboardingStepRequest) {
    return this.request("POST", `/api/v1/platform/onboarding/tenants/${tenantId}/steps`, input);
  }

  createImportPlan(tenantId: UUID, input: CreateImportPlanRequest) {
    return this.request("POST", `/api/v1/platform/onboarding/tenants/${tenantId}/import-plans`, input);
  }

  reviewImportPlan(importPlanId: UUID, reviewEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/onboarding/import-plans/${importPlanId}/review`,
      { review_evidence_checksum: reviewEvidenceChecksum },
    );
  }

  requestTenantActivation(tenantId: UUID, requestKey: string, readinessChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/onboarding/tenants/${tenantId}/activation-requests`,
      { request_key: requestKey, readiness_checksum: readinessChecksum },
    );
  }

  approveTenantActivation(activationRequestId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/onboarding/activation-requests/${activationRequestId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordOnboardingReconciliation(input: {
    run_key: string;
    source_system: string;
    source_checksum: string;
    source_row_count: number;
    target_row_count: number;
    required_step_count: 7;
    completed_step_count: number;
    blocking_item_count: number;
    report_checksum: string;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/onboarding/reconciliations", input);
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
      throw new Error(`Platform onboarding request failed with ${response.status}`);
    }

    return response.json() as Promise<{
      data: unknown;
      meta?: { replayed?: boolean };
    }>;
  }
}
