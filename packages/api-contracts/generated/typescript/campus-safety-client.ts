export type CampusSafetyRequest = Record<string, unknown>;

export interface CampusSafetyCatalog {
  data: unknown[];
  current_page?: number;
  total?: number;
}

export class CampusSafetyClient {
  constructor(
    private readonly baseUrl: string,
    private readonly tenantId: string,
    private readonly token: string,
  ) {}

  catalog(filters: Record<string, string | number> = {}) {
    const query = new URLSearchParams(Object.entries(filters).map(([key, value]) => [key, String(value)])).toString();
    return this.request(`/api/v1/campus-safety/catalog${query ? `?${query}` : ""}`) as Promise<{ data: CampusSafetyCatalog }>;
  }

  stagePolicy(input: CampusSafetyRequest) { return this.request("/api/v1/campus-safety/policies", "POST", input); }
  approvePolicy(policyId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/policies/${policyId}/approval`, "POST", input); }
  registerRiskPlan(input: CampusSafetyRequest) { return this.request("/api/v1/campus-safety/risk-plans", "POST", input); }
  scheduleDrill(input: CampusSafetyRequest) { return this.request("/api/v1/campus-safety/drills", "POST", input); }
  completeDrill(drillId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/drills/${drillId}/completion`, "POST", input); }
  openIncident(input: CampusSafetyRequest) { return this.request("/api/v1/campus-safety/incidents", "POST", input); }
  transitionIncident(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/transitions`, "POST", input); }
  captureAccountability(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/accountability-snapshots`, "POST", input); }
  recordMissingPerson(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/missing-persons`, "POST", input); }
  openReunification(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/reunification-sessions`, "POST", input); }
  recordRelease(sessionId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/reunification-sessions/${sessionId}/receipts`, "POST", input); }
  issuePublicUpdate(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/public-updates`, "POST", input); }
  closeAfterAction(incidentId: string, input: CampusSafetyRequest) { return this.request(`/api/v1/campus-safety/incidents/${incidentId}/after-action`, "POST", input); }
  reconcile(input: CampusSafetyRequest) { return this.request("/api/v1/campus-safety/reconciliations", "POST", input); }

  private async request(path: string, method = "GET", body?: CampusSafetyRequest): Promise<unknown> {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        Authorization: `Bearer ${this.token}`,
        "x-tenant-id": this.tenantId,
      },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) throw new Error(`Campus Safety API failed with ${response.status}`);
    return response.json();
  }
}
