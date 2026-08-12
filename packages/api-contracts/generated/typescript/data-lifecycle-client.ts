export type UUID = string;
type Hash = string;

export type DataLifecycleContext = {
  accessToken: string;
  tenantId: UUID;
};

export class DataLifecycleClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: DataLifecycleContext,
  ) {}

  stageRetentionPolicy(input: {
    expected_version: number;
    data_region: "pk" | "ksa" | "uae" | "eu" | "uk" | "us";
    retention_rules: Record<string, number>;
    effective_at?: string | null;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/retention-policies", input);
  }

  approveRetentionPolicy(policyId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/data-lifecycle/retention-policies/${policyId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  placeLegalHold(input: {
    hold_key: string;
    scope_type: "tenant" | "person" | "household" | "finance_document" | "learning_artifact";
    record_reference: string;
    reason_code: "litigation" | "regulatory" | "safeguarding" | "financial_dispute" | "investigation";
    evidence_checksum: Hash;
    placed_at: string;
    expires_at?: string | null;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/legal-holds", input);
  }

  releaseLegalHold(holdId: UUID, releaseEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/data-lifecycle/legal-holds/${holdId}/release`,
      { release_evidence_checksum: releaseEvidenceChecksum },
    );
  }

  submitDataSubjectRequest(input: {
    request_key: string;
    request_type: "access" | "correction" | "erasure" | "portability" | "restriction";
    jurisdiction: "pk" | "ksa" | "uae" | "gdpr" | "uk_gdpr" | "coppa";
    subject_reference: string;
    verification_evidence_checksum: Hash;
    received_at: string;
    due_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/subject-requests", input);
  }

  requestDataExport(input: {
    export_key: string;
    data_subject_request_id?: UUID | null;
    purpose_code: "subject_access" | "portability" | "tenant_archive" | "offboarding_final";
    legal_basis_code: "contract" | "legal_obligation" | "consent" | "legitimate_interest";
    dataset_scopes: string[];
    format: "jsonl" | "csv" | "pdf_a" | "zip";
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/exports", input);
  }

  approveDataExport(exportId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/data-lifecycle/exports/${exportId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  requestTenantOffboarding(input: {
    request_key: string;
    reason_code: "contract_ended" | "tenant_requested" | "migration_complete" | "non_payment" | "policy_breach";
    expected_tenant_version: number;
    retention_policy_version: number;
    final_export_id?: UUID | null;
    inventory_checksum: Hash;
    rollback_plan_checksum: Hash;
    key_destruction_plan_checksum: Hash;
    requested_for: string;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/offboarding-requests", input);
  }

  approveTenantOffboarding(requestId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/data-lifecycle/offboarding-requests/${requestId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordDestructionReceipt(input: {
    receipt_key: string;
    offboarding_request_id: UUID;
    provider_reference: string;
    expected_key_count: number;
    destroyed_key_count: number;
    expected_object_count: number;
    destroyed_object_count: number;
    expected_record_count: number;
    destroyed_record_count: number;
    executed_by_hash: Hash;
    provider_attestation_checksum: Hash;
    control_totals_checksum: Hash;
    destroyed_at: string;
    verified_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/destruction-receipts", input);
  }

  recordDataLifecycleReconciliation(input: {
    run_key: string;
    source_system: string;
    source_checksum: Hash;
    source_row_count: number;
    target_row_count: number;
    retention_policy_count: number;
    legal_hold_count: number;
    subject_request_count: number;
    export_job_count: number;
    offboarding_request_count: number;
    destruction_receipt_count: number;
    audit_receipt_count: number;
    blocking_item_count: number;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/data-lifecycle/reconciliations", input);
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
      throw new Error(`Data lifecycle request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
