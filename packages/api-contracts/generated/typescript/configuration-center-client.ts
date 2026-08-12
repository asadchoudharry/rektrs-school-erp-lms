export type ConfigurationScope = "tenant" | "institution" | "campus" | "academic_session" | "role";
export type ConfigurationEnvironment = "sandbox" | "production";

type JsonRecord = Record<string, unknown>;

export interface ConfigurationClientOptions {
  baseUrl: string;
  tenantId: string;
  accessToken: string;
  fetcher?: typeof fetch;
}

export interface ReconciliationInput {
  run_key: string;
  configuration_set_count: number;
  published_version_count: number;
  reference_value_count: number;
  sequence_count: number;
  allocation_count: number;
  drift_receipt_count: number;
  control_count: 18;
  passed_control_count: 18;
  blocking_item_count: 0;
  configuration_control_checksum: string;
  reference_control_checksum: string;
  sequence_control_checksum: string;
  report_checksum: string;
  reconciled_at: string;
}

export class ConfigurationCenterClient {
  private readonly fetcher: typeof fetch;

  constructor(private readonly options: ConfigurationClientOptions) {
    this.fetcher = options.fetcher ?? fetch;
  }

  catalog(filters: Record<string, string> = {}) {
    const query = new URLSearchParams(filters).toString();
    return this.request(`/api/v1/platform/configuration/catalog${query ? `?${query}` : ""}`);
  }

  createSet(input: {
    set_key: string; domain_code: string; scope_type: ConfigurationScope; scope_id?: string;
    schema_version: string; schema_checksum: string;
  }) {
    return this.request("/api/v1/platform/configuration/sets", "POST", input);
  }

  stageVersion(setId: string, input: {
    version: number; configuration: JsonRecord; configuration_checksum: string; schema_checksum: string;
    effective_from?: string; effective_until?: string;
  }) {
    return this.request(`/api/v1/platform/configuration/sets/${setId}/versions`, "POST", input);
  }

  previewImpact(versionId: string, input: {
    configuration_checksum: string; impact_checksum: string; affected_record_count: number; blocking_item_count: number;
  }) {
    return this.request(`/api/v1/platform/configuration/versions/${versionId}/impact-previews`, "POST", input);
  }

  approveVersion(versionId: string, input: { impact_checksum: string; approval_evidence_checksum: string }) {
    return this.request(`/api/v1/platform/configuration/versions/${versionId}/approval`, "POST", input);
  }

  publishVersion(versionId: string, input: {
    configuration_checksum: string; publication_evidence_checksum: string; published_at: string;
  }) {
    return this.request(`/api/v1/platform/configuration/versions/${versionId}/publication`, "POST", input);
  }

  createReferenceValue(catalogId: string, input: {
    value_code: string; localized_labels: Record<string, string>; sort_order: number; selectable: boolean;
    value_checksum: string; effective_from: string; effective_until?: string;
  }) {
    return this.request(`/api/v1/platform/configuration/reference-catalogs/${catalogId}/values`, "POST", input);
  }

  allocateNumber(sequenceId: string, input: {
    allocation_key: string; aggregate_id: string; period_key: string; expected_version: number;
    allocation_checksum: string; allocated_at: string;
  }) {
    return this.request(`/api/v1/platform/configuration/number-sequences/${sequenceId}/allocations`, "POST", input);
  }

  recordDrift(input: {
    probe_key: string; configuration_version_id: string; environment: ConfigurationEnvironment;
    expected_checksum: string; observed_checksum: string; evidence_checksum: string;
    observed_at: string; expires_at: string;
  }) {
    return this.request("/api/v1/platform/configuration/drift-receipts", "POST", input);
  }

  reconcile(input: ReconciliationInput) {
    return this.request("/api/v1/platform/configuration/reconciliations", "POST", input);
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
    if (!response.ok) throw new Error(`Configuration Center request failed (${response.status})`);
    return response.json();
  }
}
