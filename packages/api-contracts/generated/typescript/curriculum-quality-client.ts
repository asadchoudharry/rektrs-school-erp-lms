export type CurriculumQualityRequest = Record<string, unknown>;

export class CurriculumQualityClient {
  constructor(
    private readonly baseUrl: string,
    private readonly tenantId: string,
    private readonly accessToken: () => Promise<string>,
  ) {}

  catalog(filters = "") { return this.request(`/api/v1/curriculum-quality/catalog${filters}`, "GET"); }
  stagePolicy(input: CurriculumQualityRequest) { return this.request("/api/v1/curriculum-quality/policies", "POST", input); }
  approvePolicy(policyId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/policies/${policyId}/approval`, "POST", input); }
  createFramework(input: CurriculumQualityRequest) { return this.request("/api/v1/curriculum-quality/frameworks", "POST", input); }
  createOutcome(frameworkId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/frameworks/${frameworkId}/outcomes`, "POST", input); }
  createMap(input: CurriculumQualityRequest) { return this.request("/api/v1/curriculum-quality/maps", "POST", input); }
  approveMap(mapId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/maps/${mapId}/approval`, "POST", input); }
  createUnit(mapId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/maps/${mapId}/units`, "POST", input); }
  createLessonPlan(unitId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/units/${unitId}/lesson-plans`, "POST", input); }
  approveLessonPlan(lessonId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/lesson-plans/${lessonId}/approval`, "POST", input); }
  recordTeachingEvidence(lessonId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/lesson-plans/${lessonId}/teaching-evidence`, "POST", input); }
  linkHomework(lessonId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/lesson-plans/${lessonId}/homework-links`, "POST", input); }
  observeLesson(lessonId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/lesson-plans/${lessonId}/observations`, "POST", input); }
  createRecoveryPlan(mapId: string, input: CurriculumQualityRequest) { return this.request(`/api/v1/curriculum-quality/maps/${mapId}/recovery-plans`, "POST", input); }
  createCalendarEvent(input: CurriculumQualityRequest) { return this.request("/api/v1/curriculum-quality/calendar-events", "POST", input); }
  reconcile(input: CurriculumQualityRequest) { return this.request("/api/v1/curriculum-quality/reconciliations", "POST", input); }

  private async request(path: string, method = "GET", body?: CurriculumQualityRequest): Promise<unknown> {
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
    if (!response.ok) throw new Error(`Curriculum-quality request failed (${response.status})`);
    return response.json();
  }
}
