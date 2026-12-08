// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Scores use integer basis points from 0 through 10000.

export type UUID = string;
export type ISODateTime = string;

export type CommunicationTemplate = { id: UUID; template_key: string; channel: "sms"; body: string; content_checksum: string; status: "draft" | "published"; version: number; created_by: UUID | null; published_by: UUID | null; published_at: ISODateTime | null; can_edit: boolean; can_publish: boolean };
export type CommunicationTemplateDocument = { data: CommunicationTemplate[] };
export type CommunicationDeliveryReceipt = { id: UUID; delivery_id: UUID; campaign_id: UUID; campaign_name: string; provider: string; status: 'delivered' | 'failed' | 'pending'; delivery_status: string; failure_code: string | null; received_at: ISODateTime; processed_at: ISODateTime | null };
export type CommunicationDeliveryReceiptDocument = { data: CommunicationDeliveryReceipt[]; meta: PageMeta };
export type CreateCommunicationTemplateRequest = { template_key: string; channel: "sms"; body: string };
export type ProvisionSendqonSandboxRequest = { api_token: string; merchant_reference: string; service_actor_id: UUID };

export type LearningContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
  academicSessionId: UUID;
};

export type CreateLmsCourseRequest = {
  subject_offering_id?: UUID | null;
  code: string;
  title: string;
  summary?: string | null;
  version?: number;
  completion_policy?: Record<string, unknown>;
  standards?: string[];
  sections: Array<{
    title: string;
    release_at?: ISODateTime | null;
    items: Array<{
      kind: "video" | "audio" | "document" | "link" | "scorm" | "xapi" | "lti" | "text" | "interactive";
      title: string;
      content_reference?: string | null;
      content_checksum?: string | null;
      retention_class?: string;
      required?: boolean;
      release_at?: ISODateTime | null;
      metadata?: Record<string, unknown>;
    }>;
  }>;
};

export type EnrollLmsStudentRequest = {
  student_id: UUID;
  cohort_key?: string | null;
  enrollment_key: string;
};

export type SubmitLmsAssignmentRequest = {
  student_id: UUID;
  attempt_number: number;
  idempotency_key: string;
  artifact_reference?: string | null;
  artifact_checksum?: string | null;
  answer_checksum?: string | null;
};

export type GradeLmsSubmissionRequest = {
  score_basis_points: number;
  grading_version: number;
  publish?: boolean;
};

export type SubmitLmsQuizAttemptRequest = {
  student_id: UUID;
  attempt_number: number;
  idempotency_key: string;
  response_checksum: string;
  score_basis_points: number;
  started_at: ISODateTime;
};

export type ScheduleLiveClassRequest = {
  live_provider_profile_id: UUID;
  lms_course_id?: UUID | null;
  academic_section_id?: UUID | null;
  external_event_key: string;
  provider: "zoom" | "google_meet" | "bigbluebutton";
  title: string;
  timezone: string;
  starts_at: ISODateTime;
  ends_at: ISODateTime;
  join_policy: "enrolled_only" | "section_only" | "invited_only" | "staff_only";
  recording_policy: "disabled" | "teacher_only" | "enrolled_until_expiry";
};

export type RecordLiveAttendanceEventRequest = {
  student_id?: UUID | null;
  event_key: string;
  participant_reference_hash: string;
  event_type: "joined" | "left" | "heartbeat";
  source: "zoom" | "google_meet" | "bigbluebutton" | "manual_review";
  payload_checksum: string;
  occurred_at: ISODateTime;
};

export type CreateCommunicationCampaignRequest = {
  name: string;
  kind: "announcement" | "course_update" | "absence" | "result" | "emergency";
  template_key: string;
  content_checksum: string;
  channels: Array<"in_app" | "email" | "sms" | "whatsapp" | "push">;
  audience_filters?: Record<string, unknown>;
  consent_basis: "contract" | "legitimate_interest" | "explicit_consent" | "vital_interest";
  timezone: string;
  quiet_hours_start?: string | null;
  quiet_hours_end?: string | null;
  scheduled_for: ISODateTime;
};

export type ImportLmsInteroperabilityPackageRequest = {
  profile: "scorm_1_2" | "scorm_2004_4th";
  package_key: string;
  storage_disk: string;
  storage_path: string;
  content_checksum: string;
  manifest_checksum: string;
  mime_type: "application/zip" | "application/x-zip-compressed";
  size_bytes: number;
  launch_metadata?: Record<string, unknown>;
};

export type IngestLmsXapiStatementRequest = {
  statement_key: string;
  lms_course_id?: UUID | null;
  student_id?: UUID | null;
  actor_reference_hash: string;
  verb_iri: string;
  object_iri_hash: string;
  statement_checksum: string;
  score_basis_points?: number | null;
  completion?: boolean | null;
  success?: boolean | null;
  occurred_at: ISODateTime;
  extensions?: Record<string, unknown>;
};

export type RecordLmsLtiLaunchRequest = {
  launch_key: string;
  student_id?: UUID | null;
  nonce_hash: string;
  state_hash: string;
  subject_reference_hash: string;
  message_type: "LtiResourceLinkRequest" | "LtiDeepLinkingRequest";
  target_link_uri_hash: string;
  jwt_evidence_checksum: string;
};

export type ModerateLearningDiscussionPostRequest = {
  event_key: string;
  decision: "visible" | "hidden" | "rejected";
  reason_code: string;
  evidence_checksum: string;
};

export type IssueLearningCertificateRequest = {
  student_id: UUID;
  issuance_key: string;
  verification_hash: string;
  evidence_checksum: string;
};

export type QueueLearningRealtimeEventRequest = {
  event_key: string;
  channel_hash: string;
  event_type:
    | "course_published"
    | "assignment_graded"
    | "live_class_started"
    | "discussion_updated"
    | "certificate_issued";
  payload_checksum: string;
  audience_policy: "course_enrollment" | "academic_section" | "named_staff";
};

export type LearningCapabilities = Record<string, boolean>;
export type PageMeta = { page: number; per_page: number; total: number; last_page: number };

export type LearningOverviewDocument = {
  data: { type: "lms_communication_overviews"; id: string; attributes: {
    role_scope: "institution" | "teacher" | "student" | "guardian";
    courses: { total: number; published: number };
    enrollments: { active: number; completed: number; average_progress_basis_points: number };
    assessments: { submitted: number; graded: number };
    live_classes: { scheduled: number; completed: number };
    communications: { visible_campaigns: number; awaiting_decision: number };
    capabilities: LearningCapabilities;
  } };
};

export type LearningCourseListDocument = {
  data: Array<{ type: "lms_courses"; id: UUID; attributes: {
    code: string; title: string; summary: string | null; version: number; status: string;
    subject_offering_id: UUID | null; published_at: ISODateTime | null;
    subject_code: string | null; subject_name: string | null; teacher_name: string | null;
    role_scope: string; enrollment_count: number; average_progress_basis_points: number;
    sections: Array<{ id: UUID; title: string; position: number; release_at: ISODateTime | null; items: Array<{ id: UUID; kind: string; title: string; position: number; required: boolean; release_at: ISODateTime | null }> }>;
  } }>;
  meta: PageMeta;
};

export type LearningAssessmentViewDocument = {
  data: { type: "lms_assessment_views"; id: UUID; attributes: {
    role_scope: string;
    assignments: Array<{ id: UUID; lms_course_id: UUID; title: string; max_score_basis_points: number; attempt_limit: number; opens_at: ISODateTime | null; due_at: ISODateTime | null; status: string; course_code: string; course_title: string }>;
    submissions: Array<{ id: UUID; lms_assignment_id: UUID; student_id: UUID; attempt_number: number; status: string; artifact_checksum: string | null; score_basis_points: number | null; grading_version: number; submitted_at: ISODateTime; graded_at: ISODateTime | null; student_number: string; student_name: string }>;
    quizzes: Array<{ id: UUID; lms_course_id: UUID; title: string; attempt_limit: number; pass_basis_points: number; randomize_questions: boolean; status: string; course_code: string; course_title: string }>;
    quiz_attempts: Array<{ id: UUID; lms_quiz_id: UUID; student_id: UUID; attempt_number: number; status: string; score_basis_points: number | null; started_at: ISODateTime; submitted_at: ISODateTime | null; student_number: string; student_name: string }>;
    capabilities: LearningCapabilities;
  } };
};

export type LearningGradebookViewDocument = {
  data: { type: "lms_gradebook_views"; id: UUID; attributes: {
    role_scope: string;
    entries: Array<{ id: UUID; lms_course_id: UUID; student_id: UUID; source_type: string; source_id: UUID; score_basis_points: number; grading_version: number; status: string; published_at: ISODateTime | null; course_code: string; course_title: string; student_number: string; student_name: string }>;
    capabilities: LearningCapabilities;
  } };
};

export type LiveClassViewDocument = {
  data: { type: "live_class_views"; id: UUID; attributes: {
    role_scope: string;
    sessions: Array<{ id: UUID; lms_course_id: UUID | null; academic_section_id: UUID | null; provider: string; title: string; timezone: string; starts_at: ISODateTime; ends_at: ISODateTime; join_policy: string; recording_policy: string; status: string; course_code: string | null; course_title: string | null; section_code: string | null; section_name: string | null; attendance: { joined_events: number; left_events: number; last_event_at: ISODateTime | null } }>;
    capabilities: LearningCapabilities;
  } };
};

export type CommunicationCampaignViewDocument = {
  data: { type: "communication_campaign_views"; id: UUID; attributes: {
    role_scope: string;
    campaigns: Array<{ id: UUID; name: string; kind: string; template_key: string; channels: string[]; consent_basis: string; timezone: string; quiet_hours_start: string | null; quiet_hours_end: string | null; status: string; approved_at: ISODateTime | null; scheduled_for: ISODateTime | null; created_at: ISODateTime; delivery_summary: Array<{ channel: string; status: string; count: number }> }>;
    capabilities: LearningCapabilities;
  } };
};

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class LmsCommunicationsApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: LearningContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  getLearningOverview(): Promise<LearningOverviewDocument> {
    return this.request("GET", "/api/v1/lms/overview");
  }

  getLearningCourses(query: { q?: string; status?: string; page?: number; perPage?: number } = {}): Promise<LearningCourseListDocument> {
    return this.request("GET", this.withQuery("/api/v1/lms/courses", query));
  }

  getLearningAssessments(): Promise<LearningAssessmentViewDocument> {
    return this.request("GET", "/api/v1/lms/assessments");
  }

  getLearningGradebook(): Promise<LearningGradebookViewDocument> {
    return this.request("GET", "/api/v1/lms/gradebook");
  }

  getLiveClasses(): Promise<LiveClassViewDocument> {
    return this.request("GET", "/api/v1/live-classes/sessions");
  }

  getCommunicationDeliveryReceipts(query: { campaignId?: UUID; deliveryId?: UUID; status?: 'delivered' | 'failed' | 'pending'; page?: number; perPage?: number }): Promise<CommunicationDeliveryReceiptDocument> {\n    const params = new URLSearchParams();\n    if (query.campaignId) params.set('campaign_id', query.campaignId);\n    if (query.deliveryId) params.set('delivery_id', query.deliveryId);\n    if (query.status) params.set('status', query.status);\n    if (query.page) params.set('page', String(query.page));\n    if (query.perPage) params.set('per_page', String(query.perPage));\n    return this.request('GET', '/api/v1/communications/delivery-receipts?' + params.toString());\n  }\n\n  getCommunicationCampaigns(): Promise<CommunicationCampaignViewDocument> {
    return this.request("GET", "/api/v1/communications/campaigns");
  }

  createLmsCourse(body: CreateLmsCourseRequest): Promise<unknown> {
    if (body.sections.length === 0 || body.sections.some((section) => section.items.length === 0)) {
      throw new Error("Courses require at least one section and one learning item per section.");
    }
    return this.request("POST", "/api/v1/lms/courses", body);
  }

  publishLmsCourse(courseId: UUID): Promise<unknown> {
    return this.request("POST", `/api/v1/lms/courses/${courseId}/publication`, {});
  }

  enrollLmsStudent(courseId: UUID, body: EnrollLmsStudentRequest): Promise<unknown> {
    this.assertIdentityKey(body.enrollment_key, "Enrollment");
    return this.request("POST", `/api/v1/lms/courses/${courseId}/enrollments`, body);
  }

  submitLmsAssignment(assignmentId: UUID, body: SubmitLmsAssignmentRequest): Promise<unknown> {
    this.assertIdentityKey(body.idempotency_key, "Idempotency");
    return this.request("POST", `/api/v1/lms/assignments/${assignmentId}/submissions`, body);
  }

  gradeLmsSubmission(submissionId: UUID, body: GradeLmsSubmissionRequest): Promise<unknown> {
    this.assertBasisPoints(body.score_basis_points);
    return this.request("PUT", `/api/v1/lms/submissions/${submissionId}/grade`, body);
  }

  submitLmsQuizAttempt(quizId: UUID, body: SubmitLmsQuizAttemptRequest): Promise<unknown> {
    this.assertIdentityKey(body.idempotency_key, "Idempotency");
    this.assertBasisPoints(body.score_basis_points);
    return this.request("POST", `/api/v1/lms/quizzes/${quizId}/attempts`, body);
  }

  scheduleLiveClass(body: ScheduleLiveClassRequest): Promise<unknown> {
    this.assertIdentityKey(body.external_event_key, "External event");
    if (!body.lms_course_id && !body.academic_section_id) {
      throw new Error("A live class requires a course or academic section audience.");
    }
    return this.request("POST", "/api/v1/live-classes/sessions", body);
  }

  recordLiveAttendanceEvent(
    sessionId: UUID,
    body: RecordLiveAttendanceEventRequest,
  ): Promise<unknown> {
    this.assertIdentityKey(body.event_key, "Attendance event");
    return this.request(
      "POST",
      `/api/v1/live-classes/sessions/${sessionId}/attendance-events`,
      body,
    );
  }

  getCommunicationTemplates(): Promise<CommunicationTemplateDocument> {
    return this.request("GET", "/api/v1/communications/templates");
  }

  createCommunicationTemplate(body: CreateCommunicationTemplateRequest): Promise<{ data: CommunicationTemplate }> {
    return this.request("POST", "/api/v1/communications/templates", body);
  }

  updateCommunicationTemplate(templateId: UUID, body: { body: string }): Promise<{ data: CommunicationTemplate }> {
    return this.request("PUT", `/api/v1/communications/templates/${templateId}`, body);
  }

  publishCommunicationTemplate(templateId: UUID): Promise<{ data: CommunicationTemplate }> {
    return this.request("POST", `/api/v1/communications/templates/${templateId}/publish`, {});
  }

  getSendqonSandboxProfile(): Promise<{ data: { profile: { id: UUID; mode: "sandbox"; status: string; verified_at: ISODateTime | null; has_credentials: boolean; configuration_version: number } | null; service_actors: Array<{ id: UUID; label: string }> } }> {
    return this.request("GET", "/api/v1/communications/providers/sendqon/sandbox");
  }

  provisionSendqonSandbox(body: ProvisionSendqonSandboxRequest): Promise<{ data: { id: UUID; mode: "sandbox"; status: "disabled"; has_credentials: boolean; verified_at: null; configuration_version: number } }> {
    return this.request("PUT", "/api/v1/communications/providers/sendqon/sandbox", body);
  }

  createCommunicationCampaign(body: CreateCommunicationCampaignRequest): Promise<unknown> {
    if (new Set(body.channels).size !== body.channels.length || body.channels.length === 0) {
      throw new Error("Communication channels must be non-empty and unique.");
    }
    return this.request("POST", "/api/v1/communications/campaigns", body);
  }

  decideCommunicationCampaign(
    campaignId: UUID,
    decision: "approved" | "rejected",
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/communications/campaigns/${campaignId}/decision`,
      { decision },
    );
  }

  importLmsInteroperabilityPackage(
    courseId: UUID,
    body: ImportLmsInteroperabilityPackageRequest,
  ): Promise<unknown> {
    this.assertIdentityKey(body.package_key, "Package");
    this.assertHash(body.content_checksum, "Content checksum");
    this.assertHash(body.manifest_checksum, "Manifest checksum");
    if (!body.storage_path.startsWith(`tenants/${this.context.tenantId}/learning/`)) {
      throw new Error("Learning packages require a tenant-isolated storage path.");
    }
    if (!Number.isSafeInteger(body.size_bytes) || body.size_bytes < 1 || body.size_bytes > 536870912) {
      throw new Error("Learning packages must be between 1 byte and 512 MiB.");
    }
    return this.request(
      "POST",
      `/api/v1/lms/courses/${courseId}/interoperability-packages`,
      body,
    );
  }

  decideLmsInteroperabilityPackage(
    packageId: UUID,
    decision: "approved" | "rejected",
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/lms/interoperability-packages/${packageId}/decision`,
      { decision },
    );
  }

  ingestLmsXapiStatement(body: IngestLmsXapiStatementRequest): Promise<unknown> {
    this.assertIdentityKey(body.statement_key, "Statement");
    this.assertHash(body.actor_reference_hash, "Actor reference");
    this.assertHash(body.object_iri_hash, "Object IRI");
    this.assertHash(body.statement_checksum, "Statement checksum");
    if (body.score_basis_points !== undefined && body.score_basis_points !== null) {
      this.assertBasisPoints(body.score_basis_points);
    }
    return this.request("POST", "/api/v1/lms/xapi/statements", body);
  }

  recordLmsLtiLaunch(
    toolId: UUID,
    courseId: UUID,
    body: RecordLmsLtiLaunchRequest,
  ): Promise<unknown> {
    this.assertIdentityKey(body.launch_key, "Launch");
    this.assertHash(body.nonce_hash, "Nonce");
    this.assertHash(body.state_hash, "OIDC state");
    this.assertHash(body.subject_reference_hash, "Subject reference");
    this.assertHash(body.target_link_uri_hash, "Target link");
    this.assertHash(body.jwt_evidence_checksum, "JWT evidence");
    return this.request(
      "POST",
      `/api/v1/lms/lti/tools/${toolId}/courses/${courseId}/launches`,
      body,
    );
  }

  moderateLearningDiscussionPost(
    postId: UUID,
    body: ModerateLearningDiscussionPostRequest,
  ): Promise<unknown> {
    this.assertIdentityKey(body.event_key, "Moderation event");
    this.assertHash(body.evidence_checksum, "Moderation evidence");
    return this.request("POST", `/api/v1/lms/discussion-posts/${postId}/moderation`, body);
  }

  issueLearningCertificate(
    templateId: UUID,
    courseId: UUID,
    body: IssueLearningCertificateRequest,
  ): Promise<unknown> {
    this.assertIdentityKey(body.issuance_key, "Issuance");
    this.assertHash(body.verification_hash, "Verification");
    this.assertHash(body.evidence_checksum, "Certificate evidence");
    return this.request(
      "POST",
      `/api/v1/lms/certificate-templates/${templateId}/courses/${courseId}/issuances`,
      body,
    );
  }

  queueLearningRealtimeEvent(body: QueueLearningRealtimeEventRequest): Promise<unknown> {
    this.assertIdentityKey(body.event_key, "Realtime event");
    this.assertHash(body.channel_hash, "Channel");
    this.assertHash(body.payload_checksum, "Payload");
    return this.request("POST", "/api/v1/lms/realtime-events", body);
  }

  private assertBasisPoints(value: number): void {
    if (!Number.isSafeInteger(value) || value < 0 || value > 10000) {
      throw new Error("Scores must be safe integer basis points from 0 through 10000.");
    }
  }

  private assertIdentityKey(value: string, label: string): void {
    if (value.length < 16) {
      throw new Error(`${label} keys must contain at least 16 characters.`);
    }
  }

  private assertHash(value: string, label: string): void {
    if (!/^[a-f0-9]{64}$/.test(value)) {
      throw new Error(`${label} must be a lowercase SHA-256 hash.`);
    }
  }

  private async request<T = unknown>(
    method: "GET" | "POST" | "PUT",
    path: string,
    body?: unknown,
  ): Promise<T> {
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json",
        ...(method === "GET" ? {} : { "Content-Type": "application/json" }),
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
        "X-Academic-Session-ID": this.context.academicSessionId,
      },
      ...(method === "GET" ? {} : { body: JSON.stringify(body ?? {}) }),
    });
    if (!response.ok) {
      throw new Error(`LMS/communications request failed with ${response.status}.`);
    }
    return response.json() as Promise<T>;
  }

  private withQuery(path: string, query: { q?: string; status?: string; page?: number; perPage?: number }): string {
    const params = new URLSearchParams();
    if (query.q) params.set("q", query.q);
    if (query.status) params.set("status", query.status);
    if (query.page) params.set("page", String(query.page));
    if (query.perPage) params.set("per_page", String(query.perPage));
    const suffix = params.toString();
    return suffix ? `${path}?${suffix}` : path;
  }
}
