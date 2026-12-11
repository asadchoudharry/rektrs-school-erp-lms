// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Regenerate after an accepted API contract change; do not hand-edit in consumers.

export type UUID = string;
export type ISODate = string;

export type AcademicOperationsContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
  academicSessionId: UUID;
};

export type AcademicOperationsCapabilities = Partial<Record<
  | "submit_attendance"
  | "request_attendance_correction"
  | "approve_attendance_correction"
  | "manage_timetable"
  | "request_substitution"
  | "approve_substitution"
  | "create_exam"
  | "enter_marks"
  | "lock_marks"
  | "approve_results"
  | "publish_results"
  | "queue_report",
  boolean
>>;

export type AcademicOperationsOverviewDocument = {
  data: {
    type: "academic_operations_overviews";
    id: UUID;
    attributes: {
      role_scope: "teacher" | "institution";
      as_of_date: ISODate;
      attendance: { present: number; absent: number; late: number; excused: number; registers: number };
      timetable: { entries: number; open_conflicts: number; pending_substitutions: number };
      exams: { total: number; awaiting_marks: number; awaiting_approval: number; published: number };
      reports: { queued_or_rendering: number; ready: number };
      capabilities: AcademicOperationsCapabilities;
    };
  };
};

export type AcademicAttendanceViewDocument = {
  data: {
    type: "academic_attendance_views";
    id: string;
    attributes: {
      role_scope: "teacher" | "institution";
      date: ISODate;
      sections: Array<{ id: UUID; code: string; name: string; class_code: string; class_name: string }>;
      selected_section_id: UUID | null;
      roster: Array<{
        enrollment_id: UUID; student_id: UUID; student_number: string; roll_number: string | null; name: string;
      }>;
      registers: Array<{
        id: UUID; academic_section_id: UUID; subject_offering_id: UUID | null; timetable_entry_id: UUID | null;
        attendance_on: ISODate; scope: string; status: string; present_count: number; absent_count: number;
        late_count: number; excused_count: number; class_name: string; section_name: string;
        entries: Array<{
          id: UUID; enrollment_id: UUID; student_number: string; roll_number: string | null; name: string;
          status: string; source: string; late_minutes: number; reason: string | null; recorded_at: string;
        }>;
      }>;
      corrections: Array<{
        id: UUID; attendance_entry_id: UUID; student_number: string; name: string; from_status: string;
        to_status: string; reason: string; status: string; requested_at: string;
      }>;
      staff_register: null | {
        id: UUID; status: string; counts: { present: number; absent: number; late: number; leave: number };
        entries: Array<{ id: UUID; tenant_membership_id: UUID; name: string; role_key: string; status: string; source: string; recorded_at: string }>;
      };
      capabilities: AcademicOperationsCapabilities;
    };
  };
  meta: PageMeta;
};

export type AcademicTimetableViewDocument = {
  data: {
    type: "academic_timetable_views";
    id: string;
    attributes: {
      role_scope: "teacher" | "institution";
      entries: Array<{
        id: UUID; academic_section_id: UUID; subject_offering_id: UUID | null; teacher_membership_id: UUID | null;
        room_code: string | null; weekday: number; starts_at: string; ends_at: string; status: string; version: number;
        section_code: string; section_name: string; class_code: string; class_name: string;
        subject_code: string | null; subject_name: string | null; teacher_name: string | null;
      }>;
      conflicts: Array<{ id: UUID; timetable_entry_id: UUID; conflicting_entry_id: UUID | null; conflict_type: string; severity: string; status: string }>;
      substitutions: Array<{
        id: UUID; timetable_entry_id: UUID; occurs_on: ISODate; original_teacher_membership_id: UUID | null;
        replacement_teacher_membership_id: UUID | null; replacement_teacher_name: string | null; status: string; reason: string;
      }>;
      offerings: Array<{
        id: UUID; academic_section_id: UUID; teacher_user_id: UUID | null; subject_code: string; subject_name: string;
        section_code: string; section_name: string; class_name: string;
      }>;
      capabilities: AcademicOperationsCapabilities;
    };
  };
  meta: PageMeta;
};

export type AcademicExamViewDocument = {
  data: {
    type: "academic_exam_views";
    id: UUID;
    attributes: {
      role_scope: "teacher" | "institution";
      exams: Array<{
        id: UUID; name: string; code: string; exam_type: string; board_code: string | null; status: string;
        starts_on: ISODate; ends_on: ISODate; setup_version: number; marks_locked_at: string | null;
        approved_at: string | null; published_at: string | null;
      }>;
      assessments: Array<{
        id: UUID; exam_id: UUID; academic_section_id: UUID; subject_offering_id: UUID; title: string;
        maximum_marks_scaled: number; pass_marks_scaled: number; starts_at: string | null; ends_at: string | null;
        room_code: string | null; status: string; section_name: string; class_name: string; subject_name: string;
        result_count: number; completed_result_count: number;
      }>;
      selected_assessment_id: UUID | null;
      roster: Array<{
        enrollment_id: UUID; roll_number: string | null; student_number: string; name: string; result_id: UUID | null;
        marks: string | null; percentage_basis_points: number | null; grade_code: string | null;
        attendance_status: string | null; status: string | null; version: number | null;
      }>;
      publications: Array<{
        id: UUID; exam_id: UUID; audience: string; status: string; scheduled_for: string | null;
        published_at: string | null; delivery_channels: string[] | null; requires_acknowledgement: boolean;
      }>;
      capabilities: AcademicOperationsCapabilities;
    };
  };
  meta: PageMeta;
};

export type AcademicReportViewDocument = {
  data: {
    type: "academic_report_views";
    id: UUID;
    attributes: {
      role_scope: "teacher" | "institution";
      jobs: Array<{
        id: UUID; report_type: string; format: string; purpose: string; filters: Record<string, unknown>;
        status: string; retention_policy: string; artifact_checksum: string | null; artifact_mime: string | null;
        artifact_size_bytes: number | null; expires_at: string | null; completed_at: string | null;
        failed_at: string | null; failure_code: string | null; created_at: string; download_authorized: boolean;
      }>;
      capabilities: AcademicOperationsCapabilities;
    };
  };
  meta: PageMeta;
};

export type PageMeta = { page: number; per_page: number; total: number; last_page: number };

export type CreateTimetableEntryRequest = {
  academic_section_id: UUID;
  subject_offering_id?: UUID | null;
  teacher_membership_id?: UUID | null;
  room_code?: string | null;
  weekday: 1 | 2 | 3 | 4 | 5 | 6 | 7;
  starts_at: string;
  ends_at: string;
  notes?: string | null;
};

export type AttendanceStatus =
  | "present"
  | "absent"
  | "late"
  | "excused"
  | "leave"
  | "remote";

export type SubmitAttendanceRegisterRequest = {
  academic_section_id: UUID;
  subject_offering_id?: UUID | null;
  timetable_entry_id?: UUID | null;
  attendance_on: ISODate;
  scope: "daily" | "period" | "subject";
  entries: Array<{
    enrollment_id: UUID;
    status: AttendanceStatus;
    source?: "manual" | "qr" | "barcode" | "biometric" | "offline_sync" | "transport";
    source_event_id?: string | null;
    late_minutes?: number;
    reason?: string | null;
    recorded_at?: string | null;
  }>;
};

export type SubmitStaffAttendanceRegisterRequest = {
  attendance_on: ISODate;
  scope?: "daily" | "shift";
  entries: Array<{
    tenant_membership_id: UUID;
    status: AttendanceStatus;
    source?: "manual" | "qr" | "barcode" | "biometric" | "offline_sync";
    source_event_id?: string | null;
    late_minutes?: number;
    worked_minutes?: number | null;
    reason?: string | null;
    recorded_at?: string | null;
  }>;
};

export type AttendanceCorrectionRequest = {
  to_status: AttendanceStatus;
  reason: string;
};

export type DecisionRequest = {
  decision: "approved" | "rejected";
  decision_reason?: string | null;
};

export type TimetableSubstitutionRequest = {
  occurs_on: ISODate;
  replacement_teacher_membership_id: UUID;
  reason: string;
};

export type CreateExamSetupRequest = {
  name: string;
  code: string;
  exam_type: "term" | "weekly" | "board" | "cbse" | "online" | "practical";
  board_code?: string | null;
  grade_scale_id?: UUID | null;
  starts_on: ISODate;
  ends_on: ISODate;
  weight_basis_points?: number;
  instructions?: string | null;
  assessments: Array<{
    academic_section_id: UUID;
    subject_offering_id: UUID;
    title: string;
    maximum_marks: string;
    pass_marks: string;
    weight_basis_points?: number;
    starts_at?: string | null;
    ends_at?: string | null;
    room_code?: string | null;
    extension?: {
      type: "cbse" | "online";
      provider_code?: string | null;
      configuration?: Record<string, unknown>;
    };
  }>;
};

export type AssessmentExtensionEvidenceRequest = {
  enrollment_id: UUID;
  competency_code?: string | null;
  achievement_level?: string | null;
  evidence?: Record<string, unknown>;
  attempt_number?: number | null;
  status?: "started" | "submitted" | "graded" | "invalidated";
  started_at?: string | null;
  submitted_at?: string | null;
  score_scaled?: number | null;
  proctor_evidence_hash?: string | null;
  submission_hash?: string | null;
  timing_evidence?: Record<string, unknown>;
};

export type ResultAcknowledgementRequest = {
  recipient_type: "student" | "guardian";
  recipient_id: UUID;
  channel?: "portal" | "mobile_push" | "email" | "sms" | "whatsapp";
};

export type RecordAssessmentMarksRequest = {
  results: Array<{
    enrollment_id: UUID;
    marks?: string | null;
    attendance_status: "present" | "absent" | "excused";
    teacher_remark?: string | null;
  }>;
};

export type PublishExamResultsRequest = {
  audience?: "students" | "guardians" | "students_and_guardians" | "staff";
  scheduled_for?: string | null;
  delivery_channels?: Array<"portal" | "mobile_push" | "email" | "sms" | "whatsapp">;
};

export type QueueAcademicReportRequest = {
  report_type:
    | "attendance_register"
    | "attendance_threshold"
    | "class_timetable"
    | "teacher_timetable"
    | "marksheet"
    | "report_card"
    | "transcript"
    | "merit_list";
  format: "pdf" | "xlsx" | "csv";
  purpose: string;
  filters: {
    academic_session_id: UUID;
    academic_section_id?: UUID | null;
    exam_id?: UUID | null;
    from?: ISODate | null;
    to?: ISODate | null;
  };
};

export type SubjectInput = { code: string; name: string; subject_type: "theory" | "practical"; status: "active" | "inactive" };
export type SubjectRow = { id: UUID; type: "subjects"; attributes: SubjectInput };
export type OfferingInput = { academic_session_id: UUID; academic_section_id: UUID; subject_id: UUID; credits?: number | null };
export type OfferingRow = { id: UUID; type: "subject_offerings"; attributes: Omit<OfferingInput, "credits"> & { credits: string | null; status: string; section_code: string; section_name: string; class_name: string; subject: SubjectRow } };
export type AcademicList<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number; per_page: number } };

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class AcademicOperationsApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: AcademicOperationsContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  getSubjects(page = 1): Promise<AcademicList<SubjectRow>> {
    return this.request("GET", this.withQuery("/api/v1/academics/subjects", { page, per_page: 100 }));
  }

  createSubject(body: SubjectInput): Promise<{ data: SubjectRow }> {
    return this.request("POST", "/api/v1/academics/subjects", body);
  }

  getSubjectOfferings(sessionId: UUID, page = 1, filters: { academicSectionId?: UUID; subjectId?: UUID } = {}): Promise<AcademicList<OfferingRow>> {
    return this.request("GET", this.withQuery("/api/v1/academics/subject-offerings", {
      academic_session_id: sessionId, academic_section_id: filters.academicSectionId, subject_id: filters.subjectId, page, per_page: 100,
    }));
  }

  createSubjectOffering(body: OfferingInput): Promise<{ data: OfferingRow }> {
    return this.request("POST", "/api/v1/academics/subject-offerings", body);
  }
  updateSubjectOffering(id: UUID, body: { credits?: number | null; status?: "active" | "inactive" }): Promise<{ data: OfferingRow }> {
    return this.request("PATCH", `/api/v1/academics/subject-offerings/${id}`, body);
  }
  deleteSubjectOffering(id: UUID): Promise<{ data: { type: string; id: UUID } }> {
    return this.request("DELETE", `/api/v1/academics/subject-offerings/${id}`);
  }

  getOverview(date?: ISODate): Promise<AcademicOperationsOverviewDocument> {
    return this.request<AcademicOperationsOverviewDocument>("GET", this.withQuery("/api/v1/academic-operations/overview", { date }));
  }

  getAttendance(input: {
    date?: ISODate;
    academicSectionId?: UUID;
    scope?: "daily" | "period" | "subject";
    page?: number;
    perPage?: number;
  } = {}): Promise<AcademicAttendanceViewDocument> {
    return this.request<AcademicAttendanceViewDocument>("GET", this.withQuery("/api/v1/academic-operations/attendance", {
      date: input.date,
      academic_section_id: input.academicSectionId,
      scope: input.scope,
      page: input.page,
      per_page: input.perPage,
    }));
  }

  getTimetable(input: {
    weekday?: number;
    academicSectionId?: UUID;
    page?: number;
    perPage?: number;
  } = {}): Promise<AcademicTimetableViewDocument> {
    return this.request<AcademicTimetableViewDocument>("GET", this.withQuery("/api/v1/academic-operations/timetable", {
      weekday: input.weekday,
      academic_section_id: input.academicSectionId,
      page: input.page,
      per_page: input.perPage,
    }));
  }

  getExamWorkspace(input: {
    status?: string;
    assessmentId?: UUID;
    page?: number;
    perPage?: number;
  } = {}): Promise<AcademicExamViewDocument> {
    return this.request<AcademicExamViewDocument>("GET", this.withQuery("/api/v1/academic-operations/exam-workspace", {
      status: input.status,
      assessment_id: input.assessmentId,
      page: input.page,
      per_page: input.perPage,
    }));
  }

  getReportJobs(input: { status?: string; page?: number; perPage?: number } = {}): Promise<AcademicReportViewDocument> {
    return this.request<AcademicReportViewDocument>("GET", this.withQuery("/api/v1/academic-operations/report-jobs", {
      status: input.status,
      page: input.page,
      per_page: input.perPage,
    }));
  }

  createTimetableEntry(
    body: CreateTimetableEntryRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    return this.request(
      "POST",
      "/api/v1/academic-operations/timetable-entries",
      body,
      idempotencyKey,
    );
  }

  submitAttendanceRegister(
    body: SubmitAttendanceRegisterRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    const sourceEvents = body.entries
      .map((entry) => entry.source_event_id)
      .filter((value): value is string => value !== undefined && value !== null);
    if (new Set(sourceEvents).size !== sourceEvents.length) {
      throw new Error("Attendance source event IDs must be unique within a register.");
    }

    return this.request(
      "POST",
      "/api/v1/academic-operations/attendance-registers",
      body,
      idempotencyKey,
    );
  }

  submitStaffAttendanceRegister(
    body: SubmitStaffAttendanceRegisterRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    return this.request(
      "POST",
      "/api/v1/academic-operations/staff-attendance-registers",
      body,
      idempotencyKey,
    );
  }

  requestAttendanceCorrection(
    entryId: UUID,
    body: AttendanceCorrectionRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/attendance-entries/${entryId}/corrections`,
      body,
    );
  }

  decideAttendanceCorrection(
    correctionId: UUID,
    body: DecisionRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/attendance-corrections/${correctionId}/decision`,
      body,
    );
  }

  requestTimetableSubstitution(
    entryId: UUID,
    body: TimetableSubstitutionRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/timetable-entries/${entryId}/substitutions`,
      body,
    );
  }

  decideTimetableSubstitution(
    substitutionId: UUID,
    body: DecisionRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/timetable-substitutions/${substitutionId}/decision`,
      body,
    );
  }

  createExamSetup(body: CreateExamSetupRequest): Promise<unknown> {
    return this.request("POST", "/api/v1/academic-operations/exams", body);
  }

  recordAssessmentExtensionEvidence(
    extensionId: UUID,
    body: AssessmentExtensionEvidenceRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/assessment-extensions/${extensionId}/evidence`,
      body,
    );
  }

  recordAssessmentMarks(
    assessmentId: UUID,
    body: RecordAssessmentMarksRequest,
  ): Promise<unknown> {
    return this.request(
      "PUT",
      `/api/v1/academic-operations/assessments/${assessmentId}/marks`,
      body,
    );
  }

  lockExamResults(examId: UUID): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/exams/${examId}/result-lock`,
      {},
    );
  }

  approveExamResults(examId: UUID): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/exams/${examId}/result-approval`,
      {},
    );
  }

  publishExamResults(
    examId: UUID,
    body: PublishExamResultsRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/exams/${examId}/result-publication`,
      body,
    );
  }

  queueAcademicReport(body: QueueAcademicReportRequest): Promise<unknown> {
    if (body.purpose.trim().length === 0) {
      throw new Error("A report export purpose is required.");
    }
    return this.request(
      "POST",
      "/api/v1/academic-operations/report-jobs",
      body,
    );
  }

  acknowledgeResultPublication(
    publicationId: UUID,
    body: ResultAcknowledgementRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/academic-operations/result-publications/${publicationId}/acknowledgements`,
      body,
    );
  }

  private async request<T = unknown>(
    method: "GET" | "POST" | "PUT" | "PATCH" | "DELETE",
    path: string,
    body?: unknown,
    idempotencyKey?: string,
  ): Promise<T> {
    if (idempotencyKey !== undefined && idempotencyKey.length < 16) {
      throw new Error("Idempotency keys must contain at least 16 characters.");
    }

    const headers: Record<string, string> = {
      Accept: "application/vnd.api+json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${this.context.accessToken}`,
      "X-Tenant-ID": this.context.tenantId,
      "X-Institution-ID": this.context.institutionId,
      "X-Campus-ID": this.context.campusId,
      "X-Academic-Session-ID": this.context.academicSessionId,
    };
    if (idempotencyKey !== undefined) {
      headers["Idempotency-Key"] = idempotencyKey;
    }

    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers,
      ...(method === "GET" || (method === "DELETE" && body === undefined) ? {} : { body: JSON.stringify(body ?? {}) }),
    });
    if (!response.ok) {
      throw new Error(`School API request failed with status ${response.status}.`);
    }

    return response.json() as Promise<T>;
  }

  private withQuery(path: string, values: Record<string, string | number | undefined>): string {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(values)) {
      if (value !== undefined && value !== "") query.set(key, String(value));
    }
    const suffix = query.toString();
    return suffix ? `${path}?${suffix}` : path;
  }
}
