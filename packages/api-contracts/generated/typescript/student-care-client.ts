// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Restricted narratives, direct identities, actor hashes and evidence checksums are intentionally absent.

export type UUID = string;
export type StudentCareContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
};
export type StudentCareCapabilities = Record<string, boolean>;
export type StudentCarePrivacyBoundary = {
  direct_identity_disclosed: false;
  guardian_destination_disclosed: false;
  clinical_narrative_disclosed: false;
  safeguarding_narrative_disclosed: false;
  actor_hashes_disclosed: false;
  evidence_checksums_disclosed: false;
};
export type StudentCareDocument<T> = { data: { type: string; id: string; attributes: T }; meta?: { page: number; per_page: number; total: number; last_page: number } };

export type StudentCareOverviewDocument = StudentCareDocument<{
  role_scope: "institution" | "teacher" | "student" | "guardian";
  family: { open_requests: number; appointments_due: number; open_complaints: number };
  safety: { active_incidents: number; critical_incidents: number; scheduled_drills: number };
  wellbeing: { clinic_follow_ups: number; behaviour_review: number; active_plans: number };
  privacy_boundary: StudentCarePrivacyBoundary;
  capabilities: StudentCareCapabilities;
}>;

export type FamilyServiceDocument = StudentCareDocument<{
  role_scope: string;
  requests: Array<{ id: UUID; request_type: string; routing_code: string; priority: string; status: string; submitted_at: string; sla_due_at: string; closed_at: string | null; current_sequence: number }>;
  appointments: Array<{ id: UUID; purpose_code: string; channel: string; timezone: string; starts_at: string; ends_at: string; status: string; confirmed_at: string | null }>;
  complaints: Array<{ id: UUID; category_code: string; severity: string; status: string; submitted_at: string; sla_due_at: string; decided_at: string | null; appeal_count: number }>;
  privacy_boundary: StudentCarePrivacyBoundary;
  capabilities: StudentCareCapabilities;
}>;

export type FamilyConsentDocument = StudentCareDocument<{
  role_scope: string;
  authorities: Array<{ id: UUID; relationship_code: string; allowed_purposes: string[]; status: string; verified_at: string; expires_at: string; revoked_at: string | null }>;
  campaigns: Array<{ id: UUID; purpose_code: string; version: number; status: string; opens_at: string; closes_at: string; decision_count: number; granted_count: number; declined_count: number; withdrawn_count: number }>;
  privacy_boundary: StudentCarePrivacyBoundary;
  capabilities: StudentCareCapabilities;
}>;

export type CampusSafetyReadinessDocument = StudentCareDocument<{
  role_scope: string;
  risk_plans: Array<{ id: UUID; hazard_code: string; review_due_on: string; status: string }>;
  drills: Array<{ id: UUID; risk_plan_id: UUID; drill_type: string; status: string; scheduled_at: string; started_at: string | null; completed_at: string | null; observations: Array<{ drill_id: UUID; zone_code: string; expected_count: number; accounted_count: number; exception_count: number; observed_at: string }> }>;
  device_boundary: { roster_detail_disclosed: false; route_map_disclosed: false; contact_tree_disclosed: false };
  capabilities: StudentCareCapabilities;
}>;

export type CampusSafetyCommandDocument = StudentCareDocument<{
  role_scope: string;
  incidents: Array<{
    id: UUID; risk_plan_id: UUID; incident_type: string; severity: string; command_state: string; opened_at: string; resolved_at: string | null; current_sequence: number;
    accountability_snapshots: Array<{ id: UUID; incident_id: UUID; expected_count: number; safe_count: number; assisted_count: number; missing_count: number; unknown_count: number; captured_at: string }>;
    reunification_sessions: Array<{ id: UUID; incident_id: UUID; site_code: string; status: string; opened_at: string; closed_at: string | null; visible_release_count: number }>;
    public_updates: Array<{ id: UUID; incident_id: UUID; audience_code: string; issued_at: string }>;
  }>;
  privacy_boundary: StudentCarePrivacyBoundary;
  capabilities: StudentCareCapabilities;
}>;

export type WellbeingSupportDocument = StudentCareDocument<{
  role_scope: string;
  clinic_encounters: Array<{ id: UUID; symptom_codes: string[]; action_code: string; disposition_code: string; guardian_notification_status: string; emergency_override: boolean; occurred_at: string; follow_up_due_at: string | null }>;
  behaviour_evidence: Array<{ id: UUID; category_code: string; severity: string; points_delta: number; status: string; guardian_ack_status: string; occurred_at: string }>;
  intervention_plans: Array<{ id: UUID; source_type: string; status: string; starts_on: string; ends_on: string; expires_at: string; next_review_at: string | null }>;
  consents: Array<{ id: UUID; purpose_code: string; status: string; effective_at: string; expires_at: string | null; revoked_at: string | null }>;
  privacy_boundary: StudentCarePrivacyBoundary;
  capabilities: StudentCareCapabilities;
}>;

export type WellbeingRestrictedDocument = StudentCareDocument<{
  role_scope: "restricted_staff";
  cases: Array<{ id: UUID; category_code: string; risk_level: string; status: string; retention_hold: boolean; occurred_at: string; closed_at: string | null; current_sequence: number; latest_transition: string }>;
  disclosure_boundary: { subject_identity_disclosed: false; case_narrative_disclosed: false; owner_identity_disclosed: false; evidence_checksums_disclosed: false };
  capabilities: StudentCareCapabilities;
}>;

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class StudentCareApiClient {
  constructor(private readonly baseUrl: string, private readonly context: StudentCareContext, private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init)) {}

  getOverview(): Promise<StudentCareOverviewDocument> { return this.request("GET", "/api/v1/wellbeing/overview") as Promise<StudentCareOverviewDocument>; }
  getFamilyServices(query: { page?: number; perPage?: number } = {}): Promise<FamilyServiceDocument> {
    const params = new URLSearchParams();
    if (query.page) params.set("page", String(query.page));
    if (query.perPage) params.set("per_page", String(query.perPage));
    return this.request("GET", `/api/v1/family-engagement/services${params.size ? `?${params}` : ""}`) as Promise<FamilyServiceDocument>;
  }
  getFamilyConsents(): Promise<FamilyConsentDocument> { return this.request("GET", "/api/v1/family-engagement/consents") as Promise<FamilyConsentDocument>; }
  getSafetyReadiness(): Promise<CampusSafetyReadinessDocument> { return this.request("GET", "/api/v1/campus-safety/readiness") as Promise<CampusSafetyReadinessDocument>; }
  getSafetyCommand(): Promise<CampusSafetyCommandDocument> { return this.request("GET", "/api/v1/campus-safety/command-view") as Promise<CampusSafetyCommandDocument>; }
  getWellbeingSupport(): Promise<WellbeingSupportDocument> { return this.request("GET", "/api/v1/wellbeing/support") as Promise<WellbeingSupportDocument>; }
  getWellbeingRestricted(): Promise<WellbeingRestrictedDocument> { return this.request("GET", "/api/v1/wellbeing/restricted-casework") as Promise<WellbeingRestrictedDocument>; }

  transitionFamilyRequest(requestId: UUID, input: { sequence: number; transition_code: "triaged" | "in_progress" | "waiting_family" | "resolved" | "rejected"; evidence_checksum: string; occurred_at: string }) {
    return this.request("POST", `/api/v1/family-engagement/requests/${requestId}/transitions`, input);
  }
  confirmAppointment(appointmentId: UUID, decision: "confirmed" | "declined", confirmationChecksum: string) {
    return this.request("POST", `/api/v1/family-engagement/appointments/${appointmentId}/confirmation`, { decision, confirmation_checksum: confirmationChecksum, confirmed_at: new Date().toISOString() });
  }
  transitionSafetyIncident(incidentId: UUID, input: { sequence: number; transition_code: "command_active" | "accountability_active" | "reunification_active" | "stabilized" | "resolved"; evidence_checksum: string; occurred_at: string }) {
    return this.request("POST", `/api/v1/campus-safety/incidents/${incidentId}/transitions`, input);
  }
  transitionSafeguardingCase(caseId: UUID, input: { sequence: number; transition_code: "triaged" | "referred" | "monitoring" | "closed"; evidence_checksum: string; occurred_at: string }) {
    return this.request("POST", `/api/v1/wellbeing/safeguarding-cases/${caseId}/transitions`, input);
  }

  private async request(method: "GET" | "POST", path: string, body?: unknown): Promise<unknown> {
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json", "Content-Type": "application/json",
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId, "X-Institution-ID": this.context.institutionId, "X-Campus-ID": this.context.campusId,
      },
      ...(method === "POST" ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok) {
      const payload = await response.json().catch(() => null) as { message?: string } | null;
      throw new Error(payload?.message ?? `Student care request failed with ${response.status}.`);
    }
    return response.json();
  }
}
