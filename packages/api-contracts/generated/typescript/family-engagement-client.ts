export type UUID = string;
export type Checksum = string;
export type JsonRecord = Record<string, unknown>;

export interface FamilyEngagementCatalog {
  data: unknown[];
  meta?: JsonRecord;
}

export class FamilyEngagementClient {
  constructor(
    private readonly baseUrl: string,
    private readonly tenantId: UUID,
    private readonly token: string,
  ) {}

  catalog(filters: { status?: string; request_type?: string; priority?: string; per_page?: number } = {}) {
    const query = new URLSearchParams(
      Object.entries(filters).filter(([, value]) => value !== undefined).map(([key, value]) => [key, String(value)]),
    ).toString();
    return this.request(`/api/v1/family-engagement/catalog${query ? `?${query}` : ""}`) as Promise<FamilyEngagementCatalog>;
  }

  stagePolicy(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/policies", "POST", input);
  }

  approvePolicy(policyId: UUID, input: JsonRecord) {
    return this.request(`/api/v1/family-engagement/policies/${policyId}/approval`, "POST", input);
  }

  recordGuardianAuthority(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/guardian-authorities", "POST", input);
  }

  submitRequest(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/requests", "POST", input);
  }

  transitionRequest(requestId: UUID, input: JsonRecord) {
    return this.request(`/api/v1/family-engagement/requests/${requestId}/transitions`, "POST", input);
  }

  scheduleAppointment(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/appointments", "POST", input);
  }

  confirmAppointment(appointmentId: UUID, input: JsonRecord) {
    return this.request(`/api/v1/family-engagement/appointments/${appointmentId}/confirmation`, "POST", input);
  }

  createConsentCampaign(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/consent-campaigns", "POST", input);
  }

  recordConsent(campaignId: UUID, input: JsonRecord) {
    return this.request(`/api/v1/family-engagement/consent-campaigns/${campaignId}/receipts`, "POST", input);
  }

  submitComplaint(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/complaints", "POST", input);
  }

  decideAppeal(complaintId: UUID, input: JsonRecord) {
    return this.request(`/api/v1/family-engagement/complaints/${complaintId}/appeals`, "POST", input);
  }

  recordResolution(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/resolutions", "POST", input);
  }

  reconcile(input: JsonRecord) {
    return this.request("/api/v1/family-engagement/reconciliations", "POST", input);
  }

  private async request(path: string, method = "GET", body?: unknown): Promise<unknown> {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/json",
        Authorization: `Bearer ${this.token}`,
        "Content-Type": "application/json",
        "x-tenant-id": this.tenantId,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`Family Engagement request failed (${response.status})`);
    return response.json();
  }
}
