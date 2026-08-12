export type UUID = string;
type Hash = string;

export type DocumentCenterContext = {
  accessToken: string;
  tenantId: UUID;
};

export class DocumentCenterClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: DocumentCenterContext,
  ) {}

  stageDocumentTemplate(input: {
    template_key: string;
    version: number;
    document_type: "fee_receipt" | "student_id" | "result_card" | "certificate" | "admission_letter" | "ledger" | "attendance_report" | "custom_report";
    locale: "en" | "ur" | "ar" | "en-PK" | "ar-SA";
    page_profile: "a4_portrait" | "a4_landscape" | "letter" | "thermal_80mm" | "label";
    allowed_formats: Array<"pdf" | "xlsx" | "csv" | "thermal_80mm" | "zpl">;
    required_fields: string[];
    layout_checksum: Hash;
    policy_checksum: Hash;
  }) {
    return this.request("POST", "/api/v1/platform/documents/templates", input);
  }

  approveDocumentTemplate(templateId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request("POST", `/api/v1/platform/documents/templates/${templateId}/approval`, {
      approval_evidence_checksum: approvalEvidenceChecksum,
    });
  }

  captureDocumentSnapshot(input: {
    snapshot_key: string;
    domain: "students" | "finance" | "attendance" | "exams" | "lms" | "hr" | "inventory";
    purpose: string;
    data_classification: "internal" | "confidential" | "restricted";
    subject_scope_hash: Hash;
    query_signature: Hash;
    source_checksum: Hash;
    snapshot_checksum: Hash;
    source_record_count: number;
    frozen_record_count: number;
    captured_at: string;
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/documents/snapshots", input);
  }

  queueDocumentRender(input: {
    render_key: string;
    template_id: UUID;
    snapshot_id: UUID;
    output_format: "pdf" | "xlsx" | "csv" | "thermal_80mm" | "zpl";
    watermark_policy: "none" | "draft" | "confidential" | "copy" | "revoked";
    redaction_policy: "none" | "role_default" | "guardian_safe" | "public_verification";
    render_input_checksum: Hash;
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/documents/renders", input);
  }

  recordDocumentArtifact(renderId: UUID, input: {
    artifact_key: string;
    object_key_hash: Hash;
    content_checksum: Hash;
    verification_hash: Hash;
    media_type: string;
    byte_size: number;
    page_count?: number | null;
    row_count?: number | null;
    rendered_at: string;
    expires_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/documents/renders/${renderId}/artifacts`, input);
  }

  approveDocumentRelease(artifactId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request("POST", `/api/v1/platform/documents/artifacts/${artifactId}/release`, {
      approval_evidence_checksum: approvalEvidenceChecksum,
    });
  }

  recordDocumentDelivery(artifactId: UUID, input: {
    delivery_key: string;
    channel: "secure_download" | "portal" | "email" | "thermal_printer" | "network_printer";
    destination_hash: Hash;
    provider_receipt_hash: Hash;
    copy_count: number;
    delivered_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/documents/artifacts/${artifactId}/deliveries`, input);
  }

  revokeDocumentArtifact(artifactId: UUID, input: {
    revocation_key: string;
    reason_checksum: Hash;
    requested_by_hash: Hash;
    verified_by_hash: Hash;
    evidence_checksum: Hash;
    revoked_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/documents/artifacts/${artifactId}/revocations`, input);
  }

  recordDocumentReconciliation(input: {
    run_key: string;
    snapshot_record_count: number;
    rendered_record_count: number;
    artifact_count: number;
    released_artifact_count: number;
    delivery_receipt_count: number;
    revoked_artifact_count: number;
    control_count: number;
    passed_control_count: number;
    blocking_item_count: number;
    snapshot_control_checksum: Hash;
    artifact_control_checksum: Hash;
    delivery_control_checksum: Hash;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/documents/reconciliations", input);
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
      throw new Error(`Document Center request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
