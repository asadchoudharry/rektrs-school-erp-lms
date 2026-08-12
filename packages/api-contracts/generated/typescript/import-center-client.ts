export type UUID = string;
type Hash = string;

export type ImportCenterContext = {
  accessToken: string;
  tenantId: UUID;
};

export class ImportCenterClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: ImportCenterContext,
  ) {}

  stageImportTemplate(input: {
    template_key: string;
    version: number;
    domain: "students" | "households" | "fees" | "attendance" | "exams" | "staff" | "inventory" | "lms";
    required_columns: string[];
    foreign_key_rules: Record<string, unknown>;
    schema_signature: Hash;
  }) {
    return this.request("POST", "/api/v1/platform/imports/templates", input);
  }

  approveImportTemplate(templateId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request("POST", `/api/v1/platform/imports/templates/${templateId}/approval`, {
      approval_evidence_checksum: approvalEvidenceChecksum,
    });
  }

  createImportBatch(input: {
    batch_key: string;
    template_id: UUID;
    source_system: "smart_school_7_2" | "csv" | "xlsx" | "api";
    source_fingerprint: Hash;
    source_checksum: Hash;
    mapping_checksum: Hash;
    source_row_count: number;
    chunk_size: number;
  }) {
    return this.request("POST", "/api/v1/platform/imports/batches", input);
  }

  recordImportValidation(batchId: UUID, input: {
    validation_key: string;
    valid_row_count: number;
    invalid_row_count: number;
    duplicate_row_count: number;
    orphan_row_count: number;
    blocking_item_count: number;
    schema_signature: Hash;
    report_checksum: Hash;
    error_artifact_checksum?: Hash | null;
    validated_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/imports/batches/${batchId}/validations`, input);
  }

  approveImportBatch(batchId: UUID, validationReportChecksum: Hash, approvalEvidenceChecksum: Hash) {
    return this.request("POST", `/api/v1/platform/imports/batches/${batchId}/approval`, {
      validation_report_checksum: validationReportChecksum,
      approval_evidence_checksum: approvalEvidenceChecksum,
    });
  }

  recordImportChunk(batchId: UUID, input: {
    chunk_key: string;
    ordinal: number;
    source_row_count: number;
    target_row_count: number;
    rejected_row_count: number;
    source_checksum: Hash;
    target_checksum: Hash;
    checkpoint_checksum: Hash;
    executed_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/imports/batches/${batchId}/chunks`, input);
  }

  recordImportRollback(batchId: UUID, input: {
    rollback_key: string;
    expected_record_count: number;
    reverted_record_count: number;
    pre_rollback_checksum: Hash;
    post_rollback_checksum: Hash;
    executed_by_hash: Hash;
    verified_by_hash: Hash;
    evidence_checksum: Hash;
    rolled_back_at: string;
    verified_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/imports/batches/${batchId}/rollback`, input);
  }

  recordImportReconciliation(batchId: UUID, input: {
    run_key: string;
    source_row_count: number;
    target_row_count: number;
    rejected_row_count: number;
    control_count: number;
    passed_control_count: number;
    blocking_item_count: number;
    relationship_checksum: Hash;
    money_control_checksum?: Hash | null;
    report_checksum: Hash;
    rollback_checkpoint_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("POST", `/api/v1/platform/imports/batches/${batchId}/reconciliations`, input);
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
      throw new Error(`Import Center request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
