export type CareerAlumniRequest = Record<string, unknown>;

export interface CareerAlumniCatalog {
  data: unknown[];
  current_page: number;
  per_page: number;
  total: number;
}

export class CareerAlumniClient {
  constructor(
    private readonly baseUrl: string,
    private readonly tenantId: string,
    private readonly accessToken: () => Promise<string>,
  ) {}

  catalog(filters: Record<string, string | number> = {}) {
    const query = new URLSearchParams(Object.entries(filters).map(([key, value]) => [key, String(value)])).toString();
    return this.request(`/api/v1/career-alumni/catalog${query ? `?${query}` : ""}`) as Promise<{ data: CareerAlumniCatalog }>;
  }

  stagePolicy(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/policies", "POST", input); }
  approvePolicy(policyId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/policies/${policyId}/approval`, "POST", input); }
  createPortfolio(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/portfolios", "POST", input); }
  addEvidence(portfolioId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/portfolios/${portfolioId}/evidence`, "POST", input); }
  publishPortfolio(portfolioId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/portfolios/${portfolioId}/publication`, "POST", input); }
  createOpportunity(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/opportunities", "POST", input); }
  approveOpportunity(opportunityId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/opportunities/${opportunityId}/approval`, "POST", input); }
  submitApplication(opportunityId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/opportunities/${opportunityId}/applications`, "POST", input); }
  transitionApplication(applicationId: string, input: CareerAlumniRequest) { return this.request(`/api/v1/career-alumni/applications/${applicationId}/transitions`, "POST", input); }
  verifyPlacement(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/placements", "POST", input); }
  transitionAlumni(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/alumni/transitions", "POST", input); }
  createMentorship(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/mentorships", "POST", input); }
  recordEngagement(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/engagements", "POST", input); }
  reconcile(input: CareerAlumniRequest) { return this.request("/api/v1/career-alumni/reconciliations", "POST", input); }

  private async request(path: string, method = "GET", body?: CareerAlumniRequest): Promise<unknown> {
    const token = await this.accessToken();
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Authorization: `Bearer ${token}`,
        "Content-Type": "application/json",
        "x-tenant-id": this.tenantId,
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) throw new Error(`Career/alumni request failed (${response.status})`);
    return response.json();
  }
}
