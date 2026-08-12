type JsonRecord = Record<string, unknown>;

export interface WellbeingClientOptions {
  baseUrl: string;
  tenantId: string;
  accessToken: string;
  fetcher?: typeof fetch;
}

export interface WellbeingReconciliationInput {
  reconciliation_key: string;
  snapshot_checksum: string;
  medical_profile_count: number;
  consent_count: number;
  clinic_encounter_count: number;
  safeguarding_case_count: number;
  behaviour_incident_count: number;
  intervention_plan_count: number;
  control_count: 19;
  passed_control_count: 19;
  blocking_item_count: 0;
  verified_at: string;
}

export class WellbeingCenterClient {
  private readonly fetcher: typeof fetch;

  constructor(private readonly options: WellbeingClientOptions) {
    this.fetcher = options.fetcher ?? fetch;
  }

  catalog(filters: Record<string, string> = {}) {
    const query = new URLSearchParams(filters).toString();
    return this.request(`/api/v1/wellbeing/catalog${query ? `?${query}` : ""}`);
  }

  stagePolicy(input: {
    policy_key: string; version: number; clinical_retention_days: number; safeguarding_retention_days: number;
    safeguarding_thresholds_checksum: string; consent_rules_checksum: string; disclosure_rules_checksum: string;
    effective_at?: string;
  }) {
    return this.request("/api/v1/wellbeing/policies", "POST", input);
  }

  approvePolicy(policyId: string, input: {
    consent_rules_checksum: string; disclosure_rules_checksum: string; approval_evidence_checksum: string;
  }) {
    return this.request(`/api/v1/wellbeing/policies/${policyId}/approval`, "POST", input);
  }

  upsertMedicalProfile(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/medical-profiles", "POST", input);
  }

  recordConsent(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/consent-receipts", "POST", input);
  }

  recordClinicEncounter(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/clinic-encounters", "POST", input);
  }

  openSafeguardingCase(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/safeguarding-cases", "POST", input);
  }

  transitionSafeguardingCase(caseId: string, input: JsonRecord) {
    return this.request(`/api/v1/wellbeing/safeguarding-cases/${caseId}/transitions`, "POST", input);
  }

  recordBehaviourIncident(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/behaviour-incidents", "POST", input);
  }

  createInterventionPlan(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/intervention-plans", "POST", input);
  }

  approveInterventionPlan(planId: string, input: JsonRecord) {
    return this.request(`/api/v1/wellbeing/intervention-plans/${planId}/approval`, "POST", input);
  }

  reviewInterventionPlan(planId: string, input: JsonRecord) {
    return this.request(`/api/v1/wellbeing/intervention-plans/${planId}/reviews`, "POST", input);
  }

  recordDisclosure(input: JsonRecord) {
    return this.request("/api/v1/wellbeing/disclosure-receipts", "POST", input);
  }

  reconcile(input: WellbeingReconciliationInput) {
    return this.request("/api/v1/wellbeing/reconciliations", "POST", input);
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
    if (!response.ok) throw new Error(`Wellbeing Center request failed (${response.status})`);
    return response.json();
  }
}
