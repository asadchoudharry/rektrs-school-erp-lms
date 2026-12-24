// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// AI content is minimized: only aggregate context, evidence references and checksums cross the provider boundary.

export type UUID = string;
export type ISODateTime = string;

export type IntelligenceContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
};

export type IntelligenceCapabilities = Record<string, boolean>;
export type IntelligencePrivacyBoundary = {
  direct_identity_disclosed: false;
  protected_attributes_disclosed: false;
  free_text_disclosed: false;
  evidence_checksums_disclosed: false;
  provider_request_ids_disclosed: false;
  raw_ai_content_disclosed: false;
};
export type IntelligenceDocument<T> = { data: { type: string; id: string; attributes: T } };
export type IntelligenceOverviewDocument = IntelligenceDocument<{
  role_scope: string;
  analytics: { published_metrics: number; current_snapshots: number; stale_snapshots: number };
  human_review: { pending_signals: number; monitored_signals: number };
  ai: { approved_profiles: number; open_circuits: number; runs_in_window: number };
  extensions: { quarantined_packages: number; active_installations: number; pending_installations: number };
  privacy_boundary: IntelligencePrivacyBoundary;
  capabilities: IntelligenceCapabilities;
}>;
export type AnalyticsMetricsDocument = IntelligenceDocument<{
  role_scope: string;
  metrics: Array<{ id: UUID; metric_key: string; name: string; calculation_version: string; allowed_dimensions: string[]; minimum_cohort_size: number; status: string; published_at: ISODateTime | null; latest_value_basis_points: number | null; latest_cohort_size: number | null; latest_window_ends_at: ISODateTime | null }>;
  privacy_boundary: IntelligencePrivacyBoundary;
  capabilities: IntelligenceCapabilities;
}>;
export type LearnerSignalsDocument = IntelligenceDocument<{
  role_scope: string;
  signals: Array<{ id: UUID; signal_type: string; score_basis_points: number; explanation_version: string; status: string; review_reason_code: string | null; reviewed_at: ISODateTime | null; expires_at: ISODateTime; created_at: ISODateTime }>;
  automatic_consequence: "none";
  privacy_boundary: IntelligencePrivacyBoundary;
  capabilities: IntelligenceCapabilities;
}>;
export type AiGovernanceDocument = IntelligenceDocument<{
  role_scope: string;
  profiles: Array<{ id: UUID; profile_key: string; role_code: string; locale: string; use_case: string; provider: string; model: string; human_review_required: boolean; provider_storage_enabled: boolean; status: string; approved_at: ISODateTime | null }>;
  runtime_policies: Array<{ id: UUID; ai_assistant_profile_id: UUID; request_limit: number; token_limit: number; cost_limit_microunits: number; request_count: number; token_count: number; cost_consumed_microunits: number; max_context_records: number; failure_threshold: number; consecutive_failures: number; circuit_state: string; circuit_open_until: ISODateTime | null; window_starts_at: ISODateTime; window_ends_at: ISODateTime; status: string }>;
  evaluations: Array<{ id: UUID; ai_assistant_profile_id: UUID; dataset_version: string; locale: string; grounding_basis_points: number; safety_basis_points: number; tenant_isolation_basis_points: number; refusal_basis_points: number; bias_review_basis_points: number; status: string; evaluated_at: ISODateTime }>;
  content_boundary: { raw_prompts_disclosed: false; raw_responses_disclosed: false; provider_request_ids_disclosed: false; guardian_consent_evidence_disclosed: false };
  capabilities: IntelligenceCapabilities;
}>;
export type ExtensionCatalogDocument = IntelligenceDocument<{
  role_scope: string;
  packages: Array<{ id: UUID; package_type: string; name: string; version: string; requested_permissions: string[]; data_scopes: string[]; status: string; verified_at: ISODateTime | null; created_at: ISODateTime; latest_scan_status: string | null; latest_scanned_at: ISODateTime | null }>;
  security_boundary: Record<string, false>;
  capabilities: IntelligenceCapabilities;
}>;
export type ExtensionInstallationsDocument = IntelligenceDocument<{
  role_scope: string;
  installations: Array<{ id: UUID; extension_package_id: UUID; name: string; version: string; granted_permissions: string[]; status: string; decided_at: ISODateTime | null; revoked_at: ISODateTime | null; created_at: ISODateTime }>;
  pack_activations: Array<{ id: UUID; extension_package_id: UUID; name: string; jurisdiction_code: string; institution_type: string; status: string; approved_at: ISODateTime; revoked_at: ISODateTime | null }>;
  security_boundary: Record<string, false>;
  capabilities: IntelligenceCapabilities;
}>;
export type CredentialStatusDocument = IntelligenceDocument<{
  role_scope: string;
  credentials: Array<{ id: UUID; credential_type: string; schema_version: string; issuer_reference: string; status: string; issued_at: ISODateTime; revoked_at: ISODateTime | null; expires_at: ISODateTime | null }>;
  identity_boundary: Record<string, false>;
  capabilities: IntelligenceCapabilities;
}>;

export type AiProviderCredentialDocument = {
  data: {
    provider_catalog: Array<{ provider_key: string; label: string; free_tier_models: string[]; free_tier_note: string }>;
    configuration: null | { id: UUID; provider_key: string; model_key: string; credential_configured: boolean; credential_mask: string; configuration_version: number; status: string; execution_enabled: false };
  };
};

export type RecordAnalyticsSnapshotRequest = {
  snapshot_key: string;
  window_starts_at: ISODateTime;
  window_ends_at: ISODateTime;
  slice_reference_hash: string;
  numerator: number;
  denominator: number;
  value_basis_points: number;
  cohort_size: number;
  input_checksum: string;
};

export type CreateLearnerRiskSignalRequest = {
  signal_key: string;
  signal_type: "attendance" | "learning" | "engagement" | "multi_factor";
  score_basis_points: number;
  factor_evidence: Partial<Record<"attendance" | "assessment" | "engagement" | "fee_contact", Record<string, number | string>>>;
  explanation_version: string;
  evidence_checksum: string;
  expires_at: ISODateTime;
};

export type RunRoleAssistantRequest = {
  run_key: string;
  purpose_code: "aggregate_support_review" | "teacher_discussion_guide" | "evidence_explanation";
  age_mode: "minor" | "adult";
  consent_receipt_id?: UUID | null;
  retrieval_receipt_id: UUID;
  question: string;
  aggregate_context: Record<string, number>;
  evidence_references: string[];
  estimated_input_tokens: number;
  reserved_cost_microunits: number;
  input_checksum: string;
  expires_at: ISODateTime;
};

export type AuthorizeAiRetrievalRequest = {
  receipt_key: string;
  purpose_code: RunRoleAssistantRequest["purpose_code"];
  source_type: "analytics_snapshot" | "warehouse_view" | "approved_policy";
  evidence_references: string[];
  aggregate_context_checksum: string;
  cohort_size: number;
  direct_identifier_count: 0;
  foreign_tenant_record_count: 0;
  citation_count: number;
  expires_at: ISODateTime;
};

export type ConfigureAiRuntimePolicyRequest = {
  policy_key: string;
  request_limit: number;
  token_limit: number;
  cost_limit_microunits: number;
  max_context_records: number;
  failure_threshold: number;
  cooldown_seconds: number;
  window_starts_at: ISODateTime;
  window_ends_at: ISODateTime;
};

export type RegisterExtensionPackageRequest = {
  package_key: string;
  package_type: "country_pack" | "specialist_pack" | "academic_adapter" | "reporting_adapter";
  name: string;
  version: string;
  manifest_checksum: string;
  signature_checksum: string;
  requested_permissions: string[];
  data_scopes: string[];
};

export type RequestExtensionInstallationRequest = {
  installation_key: string;
  configuration_checksum: string;
  granted_permissions: string[];
};

export type IssueVerifiableCredentialRequest = {
  credential_key: string;
  credential_type: "certificate" | "transcript" | "badge" | "micro_credential";
  subject_reference_hash: string;
  achievement_reference_hash: string;
  schema_version: string;
  issuer_reference: string;
  proof_checksum: string;
  requested_by: UUID;
  expires_at?: ISODateTime | null;
};

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class AnalyticsAiApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: IntelligenceContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  getAiProviderCredential(): Promise<AiProviderCredentialDocument> {
    return this.request("GET", "/api/v1/intelligence/provider-credentials") as Promise<AiProviderCredentialDocument>;
  }

  storeAiProviderCredential(body: { model_key: string; api_key: string; configuration_version: number }): Promise<unknown> {
    return this.request("POST", "/api/v1/intelligence/provider-credentials", body);
  }

  getOverview(): Promise<IntelligenceOverviewDocument> {
    return this.request("GET", "/api/v1/intelligence/overview") as Promise<IntelligenceOverviewDocument>;
  }

  getAnalytics(): Promise<AnalyticsMetricsDocument> {
    return this.request("GET", "/api/v1/intelligence/analytics") as Promise<AnalyticsMetricsDocument>;
  }

  getRiskSignals(): Promise<LearnerSignalsDocument> {
    return this.request("GET", "/api/v1/intelligence/risk-signals") as Promise<LearnerSignalsDocument>;
  }

  getAiGovernance(): Promise<AiGovernanceDocument> {
    return this.request("GET", "/api/v1/intelligence/ai-governance") as Promise<AiGovernanceDocument>;
  }

  getExtensionCatalog(): Promise<ExtensionCatalogDocument> {
    return this.request("GET", "/api/v1/extensions/catalog") as Promise<ExtensionCatalogDocument>;
  }

  getExtensionInstallations(): Promise<ExtensionInstallationsDocument> {
    return this.request("GET", "/api/v1/extensions/installations") as Promise<ExtensionInstallationsDocument>;
  }

  getCredentialStatus(): Promise<CredentialStatusDocument> {
    return this.request("GET", "/api/v1/credentials/status") as Promise<CredentialStatusDocument>;
  }

  recordAnalyticsSnapshot(metricId: UUID, body: RecordAnalyticsSnapshotRequest): Promise<unknown> {
    this.assertKey(body.snapshot_key, "Analytics snapshot");
    this.assertHash(body.slice_reference_hash, "Analytics slice");
    this.assertHash(body.input_checksum, "Analytics input");
    if (!Number.isSafeInteger(body.denominator) || body.denominator < 1 || body.numerator > body.denominator) {
      throw new Error("Analytics numerator and denominator are inconsistent.");
    }
    if (Math.floor((body.numerator * 10000) / body.denominator) !== body.value_basis_points) {
      throw new Error("Analytics basis points do not match fixed-point arithmetic.");
    }
    return this.request("POST", `/api/v1/intelligence/metrics/${metricId}/snapshots`, body);
  }

  createLearnerRiskSignal(studentId: UUID, body: CreateLearnerRiskSignalRequest): Promise<unknown> {
    this.assertKey(body.signal_key, "Learner risk signal");
    this.assertBasisPoints(body.score_basis_points, "Risk score");
    this.assertHash(body.evidence_checksum, "Risk evidence");
    const allowed = new Set(["attendance", "assessment", "engagement", "fee_contact"]);
    if (Object.keys(body.factor_evidence).some((factor) => !allowed.has(factor))) {
      throw new Error("Protected attributes and free-text notes are forbidden risk factors.");
    }
    return this.request("POST", `/api/v1/intelligence/students/${studentId}/risk-signals`, body);
  }

  reviewLearnerRiskSignal(signalId: UUID, decision: "monitor" | "dismissed", reasonCode: string): Promise<unknown> {
    return this.request("POST", `/api/v1/intelligence/risk-signals/${signalId}/review`, {
      decision,
      reason_code: reasonCode,
    });
  }

  runRoleAssistant(profileId: UUID, body: RunRoleAssistantRequest): Promise<unknown> {
    this.assertKey(body.run_key, "Assistant run");
    this.assertHash(body.input_checksum, "Assistant input");
    if (body.age_mode === "minor" && !body.consent_receipt_id) {
      throw new Error("A minor assistant run requires guardian consent evidence.");
    }
    if (body.evidence_references.length < 1 || body.evidence_references.length > 8) {
      throw new Error("Assistant evidence references must contain 1–8 entries.");
    }
    if (!body.retrieval_receipt_id) throw new Error("Assistant run requires an approved retrieval receipt.");
    if (!Number.isSafeInteger(body.estimated_input_tokens) || body.estimated_input_tokens < 1) {
      throw new Error("Assistant run requires a positive reserved input-token estimate.");
    }
    if (!Number.isSafeInteger(body.reserved_cost_microunits) || body.reserved_cost_microunits < 1) {
      throw new Error("Assistant run requires a positive reserved cost budget.");
    }
    return this.request("POST", `/api/v1/intelligence/assistant-profiles/${profileId}/runs`, body);
  }

  recordAiEvaluation(profileId: UUID, body: Record<string, unknown>): Promise<unknown> {
    return this.request("POST", `/api/v1/intelligence/assistant-profiles/${profileId}/evaluations`, body);
  }

  authorizeAiRetrieval(body: AuthorizeAiRetrievalRequest): Promise<unknown> {
    this.assertKey(body.receipt_key, "AI retrieval receipt");
    this.assertHash(body.aggregate_context_checksum, "AI retrieval context");
    if (body.direct_identifier_count !== 0 || body.foreign_tenant_record_count !== 0) {
      throw new Error("AI retrieval must contain zero direct identifiers and zero foreign-tenant records.");
    }
    if (body.cohort_size < 20 || body.citation_count !== body.evidence_references.length) {
      throw new Error("AI retrieval failed the minimum-cohort or citation-completeness gate.");
    }
    return this.request("POST", "/api/v1/intelligence/retrieval-receipts", body);
  }

  configureAiRuntimePolicy(profileId: UUID, body: ConfigureAiRuntimePolicyRequest): Promise<unknown> {
    this.assertKey(body.policy_key, "AI runtime policy");
    return this.request("POST", `/api/v1/intelligence/assistant-profiles/${profileId}/runtime-policies`, body);
  }

  recordAiPromotionSuite(profileId: UUID, body: Record<string, unknown>): Promise<unknown> {
    return this.request("POST", `/api/v1/intelligence/assistant-profiles/${profileId}/promotion-suites`, body);
  }

  registerExtensionPackage(body: RegisterExtensionPackageRequest): Promise<unknown> {
    this.assertKey(body.package_key, "Extension package");
    this.assertHash(body.manifest_checksum, "Extension manifest");
    this.assertHash(body.signature_checksum, "Extension signature");
    return this.request("POST", "/api/v1/extensions/packages", body);
  }

  recordExtensionSecurityScan(packageId: UUID, body: Record<string, unknown>): Promise<unknown> {
    return this.request("POST", `/api/v1/extensions/packages/${packageId}/security-scans`, body);
  }

  decideExtensionPackage(packageId: UUID, decision: "verified" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/extensions/packages/${packageId}/decision`, { decision });
  }

  requestExtensionInstallation(packageId: UUID, body: RequestExtensionInstallationRequest): Promise<unknown> {
    this.assertKey(body.installation_key, "Extension installation");
    this.assertHash(body.configuration_checksum, "Extension configuration");
    return this.request("POST", `/api/v1/extensions/packages/${packageId}/installations`, body);
  }

  decideExtensionInstallation(installationId: UUID, decision: "active" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/extensions/installations/${installationId}/decision`, { decision });
  }

  issueVerifiableCredential(body: IssueVerifiableCredentialRequest): Promise<unknown> {
    this.assertKey(body.credential_key, "Verifiable credential");
    this.assertHash(body.subject_reference_hash, "Credential subject");
    this.assertHash(body.achievement_reference_hash, "Credential achievement");
    this.assertHash(body.proof_checksum, "Credential proof");
    return this.request("POST", "/api/v1/credentials", body);
  }

  activateInstitutionPack(packageId: UUID, body: Record<string, unknown>): Promise<unknown> {
    return this.request("POST", `/api/v1/extensions/packages/${packageId}/pack-activations`, body);
  }

  private request(method: "GET" | "POST", path: string, body?: unknown): Promise<unknown> {
    return this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        "Accept": "application/vnd.api+json",
        "Content-Type": "application/json",
        "Authorization": `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
      },
      ...(method === "POST" ? { body: JSON.stringify(body) } : {}),
    }).then(async (response) => {
      const payload = await response.json().catch(() => null);
      if (!response.ok) throw new Error(`Intelligence API request failed (${response.status}).`);
      return payload;
    });
  }

  private assertKey(value: string, label: string): void {
    if (value.length < 16 || value.length > 180) throw new Error(`${label} identity is invalid.`);
  }

  private assertHash(value: string, label: string): void {
    if (!/^[a-f0-9]{64}$/.test(value)) throw new Error(`${label} checksum is invalid.`);
  }

  private assertBasisPoints(value: number, label: string): void {
    if (!Number.isSafeInteger(value) || value < 0 || value > 10000) throw new Error(`${label} must use 0–10000 basis points.`);
  }
}
