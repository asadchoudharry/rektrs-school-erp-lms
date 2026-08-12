export type DataQualityRuleType = "required" | "unique" | "format" | "reference" | "range" | "balance" | "sequence";
export type DataQualitySeverity = "info" | "warning" | "error" | "critical";

type JsonRecord = Record<string, unknown>;

export interface DataQualityClientOptions {
  baseUrl: string;
  tenantId: string;
  accessToken: string;
  fetcher?: typeof fetch;
}

export interface DataQualityReconciliationInput {
  reconciliation_key: string;
  contract_count: number;
  rule_count: number;
  run_count: number;
  exception_count: number;
  duplicate_cluster_count: number;
  remediation_action_count: number;
  control_count: 20;
  passed_control_count: 20;
  blocking_item_count: 0;
  identity_control_checksum: string;
  relationship_control_checksum: string;
  money_control_checksum: string;
  report_checksum: string;
  reconciled_at: string;
}

export class DataQualityCenterClient {
  private readonly fetcher: typeof fetch;

  constructor(private readonly options: DataQualityClientOptions) {
    this.fetcher = options.fetcher ?? fetch;
  }

  catalog(filters: Record<string, string> = {}) {
    const query = new URLSearchParams(filters).toString();
    return this.request(`/api/v1/platform/data-quality/catalog${query ? `?${query}` : ""}`);
  }

  createContract(input: {
    contract_key: string; domain_code: string; dataset_code: string; version: number;
    schema_checksum: string; mapping_checksum: string; effective_from?: string;
  }) {
    return this.request("/api/v1/platform/data-quality/contracts", "POST", input);
  }

  approveContract(contractId: string, input: {
    schema_checksum: string; mapping_checksum: string; approval_evidence_checksum: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/contracts/${contractId}/approval`, "POST", input);
  }

  createRule(contractId: string, input: {
    rule_code: string; rule_type: DataQualityRuleType; severity: DataQualitySeverity;
    rule_definition: JsonRecord; rule_checksum: string; blocking: boolean;
  }) {
    return this.request(`/api/v1/platform/data-quality/contracts/${contractId}/rules`, "POST", input);
  }

  startRun(input: {
    run_key: string; contract_id: string; source_system: string; schema_checksum: string;
    source_snapshot_checksum: string; profiled_row_count: number; expected_rule_count: number; started_at: string;
  }) {
    return this.request("/api/v1/platform/data-quality/runs", "POST", input);
  }

  recordResult(runId: string, input: {
    rule_id: string; evaluated_row_count: number; passed_row_count: number; failed_row_count: number;
    failure_sample_checksum?: string; result_checksum: string; observed_at: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/runs/${runId}/results`, "POST", input);
  }

  triageException(exceptionId: string, input: {
    steward_reference: string;
    disposition_code: "correct_source" | "merge_candidate" | "accept_with_evidence" | "escalate_owner";
    evidence_checksum: string; triage_evidence_checksum: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/exceptions/${exceptionId}/triage`, "POST", input);
  }

  decideDuplicate(clusterId: string, input: {
    decision: "merge" | "keep_separate"; survivor_reference_hash?: string;
    evidence_checksum: string; decision_evidence_checksum: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/duplicate-clusters/${clusterId}/decision`, "POST", input);
  }

  createRemediation(input: {
    plan_key: string; domain_code: string; exception_count: number; expected_action_count: number;
    preview_checksum: string; rollback_checkpoint_checksum: string; expires_at: string;
  }) {
    return this.request("/api/v1/platform/data-quality/remediation-plans", "POST", input);
  }

  approveRemediation(planId: string, input: {
    preview_checksum: string; rollback_checkpoint_checksum: string; approval_evidence_checksum: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/remediation-plans/${planId}/approval`, "POST", input);
  }

  recordRemediationAction(planId: string, input: {
    sequence: number; affected_row_count: number; before_checksum: string; after_checksum: string;
    execution_receipt_checksum: string; executed_at: string;
  }) {
    return this.request(`/api/v1/platform/data-quality/remediation-plans/${planId}/actions`, "POST", input);
  }

  reconcile(input: DataQualityReconciliationInput) {
    return this.request("/api/v1/platform/data-quality/reconciliations", "POST", input);
  }

  private async request(path: string, method = "GET", body?: unknown): Promise<unknown> {
    const response = await this.fetcher(`${this.options.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json",
        Authorization: `Bearer ${this.options.accessToken}`,
        "Content-Type": "application/json",
        "x-tenant-id": this.options.tenantId,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`Data Quality Center request failed (${response.status})`);
    return response.json();
  }
}
