// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Regenerate after an accepted API contract change; do not hand-edit in consumers.

export type UUID = string;
export type ISODate = string;

export type SisRequestContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
  academicSessionId?: UUID;
};

export type StudentDocument = {
  data: {
    type: "students";
    id: UUID;
    attributes: {
      institution_id: UUID;
      household_id: UUID | null;
      student_number: string;
      profile_version: number;
      given_name: string;
      middle_name: string | null;
      family_name: string | null;
      date_of_birth: ISODate | null;
      gender: string | null;
      email: string | null;
      phone: string | null;
      admitted_on: ISODate;
      status: string;
      household: {
        id: UUID;
        number: string;
        name: string;
        primary_language: string | null;
        profile_version: number;
      } | null;
      guardians: Array<{
        id: UUID;
        profile_version: number;
        given_name: string;
        family_name: string | null;
        email: string | null;
        phone: string | null;
        relationship: string | null;
        is_primary: boolean;
        has_financial_responsibility: boolean;
        can_pick_up: boolean;
      }>;
      active_enrollment: {
        id: UUID;
        version: number;
        campus_id: UUID;
        academic_session_id: UUID;
        academic_section_id: UUID;
        roll_number: string | null;
        started_on: ISODate;
      } | null;
      latest_enrollment: {
        id: UUID;
        version: number;
        campus_id: UUID;
        academic_session_id: UUID;
        academic_section_id: UUID;
        roll_number: string | null;
        status: string;
        started_on: ISODate;
        ended_on: ISODate | null;
      } | null;
      lifecycle_events?: Array<{
        id: UUID;
        type: string;
        reason: string | null;
        occurred_at: string;
      }>;
    };
  };
};

export type StudentCollectionDocument = {
  data: StudentDocument["data"][];
  links?: Record<string, unknown>;
  meta: Record<string, unknown>;
};

export type AcademicStructureDocument = {
  data: {
    type: "academic_structures";
    id: UUID;
    attributes: {
      current_campus_id: UUID | null;
      campuses: Array<{ id: UUID; code: string; name: string }>;
      sessions: Array<{
        id: UUID;
        campus_id: UUID;
        code: string;
        name: string;
        starts_on: ISODate;
        ends_on: ISODate;
        status: string;
        is_current: boolean;
        active_enrollments: number;
      }>;
      programs: Array<{
        id: UUID;
        code: string;
        name: string;
        kind: string;
        classes: Array<{
          id: UUID;
          code: string;
          name: string;
          sequence: number;
          sections: Array<{
            id: UUID;
            campus_id: UUID;
            code: string;
            name: string;
            capacity: number | null;
            active_enrollments: number;
          }>;
        }>;
      }>;
      number_sequences: {
        student: UUID | null;
        household: UUID | null;
      };
      totals: {
        campuses: number;
        sessions: number;
        programs: number;
        classes: number;
        sections: number;
        capacity: number;
        active_enrollments: number;
      };
    };
  };
};

export type SisPortalViewDocument = {
  data: {
    type: "sis_portal_views";
    id: UUID;
    attributes: {
      role_type: "student" | "guardian";
      students: StudentDocument["data"][];
      capabilities: string[];
    };
  };
};

export type GuardianStudentRecordsDocument = {
  data: {
    type: "guardian_student_records";
    id: UUID;
    attributes: {
      attendance: Array<{ id: UUID; attendance_on: ISODate; status: string; late_minutes: number | null }>;
      attendance_has_more: boolean;
      finance_allowed: boolean;
      invoices: Array<{ id: UUID; document_number: string; currency: string; total_minor: number; open_minor: number; status: string; issued_on: ISODate; due_on: ISODate }>;
      finance_has_more: boolean;
      page: number;
    };
  };
};

export type LinkSisPortalIdentityRequest = {
  user_id: UUID;
  role_type: "student" | "guardian";
  student_id?: UUID | null;
  guardian_id?: UUID | null;
};

export type SisPortalIdentityDocument = {
  data: {
    type: "sis_portal_identities";
    id: UUID;
    attributes: {
      user_id: UUID;
      role_type: "student" | "guardian";
      student_id: UUID | null;
      guardian_id: UUID | null;
      status: string;
      replayed: boolean;
    };
  };
};

export type RequestStudentProfileCorrection = {
  expected_student_version: number;
  guardian_id?: UUID | null;
  expected_guardian_version?: number | null;
  expected_household_version?: number | null;
  changes: Partial<{
    given_name: string;
    middle_name: string | null;
    family_name: string | null;
    date_of_birth: ISODate;
    gender: string | null;
    student_email: string | null;
    student_phone: string | null;
    guardian_given_name: string;
    guardian_family_name: string | null;
    guardian_email: string | null;
    guardian_phone: string | null;
    household_name: string;
    primary_language: string | null;
  }>;
  reason: string;
  evidence_checksum: string;
};

export type StudentProfileCorrectionDocument = {
  data: {
    type: "student_profile_corrections";
    id: UUID;
    attributes: {
      student_id: UUID;
      guardian_id: UUID | null;
      household_id: UUID | null;
      change_keys: string[];
      status: "pending" | "approved" | "rejected";
      expected_student_version: number;
      requested_at: string;
      decided_at: string | null;
    };
  };
};

export type HouseholdDocument = {
  type: "households";
  id: UUID;
  attributes: {
    number: string;
    name: string;
    profile_version: number;
    primary_language: string | null;
    guardians: Array<{ id: UUID; name: string; profile_version: number }>;
  };
};

export type HouseholdCollectionDocument = {
  data: HouseholdDocument[];
  meta: Record<string, unknown>;
};

export type RequestStudentHouseholdTransfer = {
  source_household_id: UUID;
  target_household_id: UUID;
  target_primary_guardian_id: UUID;
  expected_student_version: number;
  expected_source_household_version: number;
  expected_target_household_version: number;
  target_relationship: string;
  target_financial_responsibility: boolean;
  target_can_pick_up: boolean;
  reason: string;
  evidence_checksum: string;
};

export type StudentHouseholdTransferDocument = {
  data: {
    type: "student_household_transfers";
    id: UUID;
    attributes: {
      student_id: UUID;
      source_household_id: UUID;
      target_household_id: UUID;
      target_primary_guardian_id: UUID;
      status: "pending" | "approved" | "rejected";
      requested_at: string;
      decided_at: string | null;
    };
  };
};

export type StudentHouseholdTransferCollectionDocument = {
  data: StudentHouseholdTransferDocument["data"][];
};

export type RequestStudentDuplicateReview = {
  canonical_student_id: UUID;
  duplicate_student_id: UUID;
  expected_canonical_version: number;
  expected_duplicate_version: number;
  matching_signals: Array<"same_name" | "same_date_of_birth" | "same_guardian_contact" | "same_legacy_identity" | "manual_document_match">;
  confidence_basis_points: number;
  reason: string;
  evidence_checksum: string;
};

export type StudentDuplicateCaseDocument = {
  data: {
    type: "student_duplicate_cases";
    id: UUID;
    attributes: {
      canonical_student_id: UUID;
      duplicate_student_id: UUID;
      matching_signals: string[];
      confidence_basis_points: number;
      status: "pending" | "canonicalized" | "not_duplicate";
      requested_at: string;
      decided_at: string | null;
    };
  };
};

export type StudentDuplicateCaseCollectionDocument = {
  data: StudentDuplicateCaseDocument["data"][];
};

type EnrollStudentRequestBase = {
  student_number_sequence_id: UUID;
  household_number_sequence_id: UUID;
  period_key: string;
  given_name: string;
  middle_name?: string | null;
  family_name?: string | null;
  date_of_birth: ISODate;
  gender?: string | null;
  student_email?: string | null;
  student_phone?: string | null;
  admitted_on: ISODate;
  household_name: string;
  primary_language?: string | null;
  guardian_given_name: string;
  guardian_family_name?: string | null;
  guardian_relationship: string;
  guardian_financial_responsibility?: boolean;
  guardian_can_pick_up?: boolean;
  academic_section_id: UUID;
  roll_number?: string | null;
};

export type EnrollStudentRequest = EnrollStudentRequestBase & (
  | { guardian_email: string; guardian_phone?: string | null }
  | { guardian_email?: string | null; guardian_phone: string }
);

export type PromoteStudentRequest = {
  expected_enrollment_id: UUID;
  expected_enrollment_version: number;
  target_academic_session_id: UUID;
  target_academic_section_id: UUID;
  effective_on: ISODate;
  roll_number?: string | null;
  reason?: string | null;
};

export type TransferStudentRequest = {
  expected_enrollment_id: UUID;
  expected_enrollment_version: number;
  target_campus_id: UUID;
  target_academic_session_id: UUID;
  target_academic_section_id: UUID;
  effective_on: ISODate;
  roll_number?: string | null;
  reason: string;
};

export type CloseStudentLifecycleRequest = {
  expected_enrollment_id: UUID;
  expected_enrollment_version: number;
  effective_on: ISODate;
  reason: string;
};

export type MigrationRehearsalRequest = {
  source_name: string;
  source_fingerprint: string;
  sanitized_at: string;
  contains_direct_identifiers: false;
  expected_counts: Record<string, number>;
  observed_counts: Record<string, number>;
  checks: Array<{
    name: string;
    status: "passed" | "review" | "blocked";
    source_count?: number | null;
    target_count?: number | null;
    difference?: number | null;
    details?: Record<string, unknown>;
  }>;
  review_items: Array<{
    severity: "warning" | "blocking";
    issue_type: string;
    source_table: string;
    source_id?: string | null;
    payload?: Record<string, unknown>;
  }>;
};

export type MigrationBatchDocument = {
  data: {
    type: "sis_migration_batches";
    id: UUID;
    attributes: {
      replayed: boolean;
      status: string;
    };
  };
};

type HttpTransport = (
  input: string,
  init: RequestInit,
) => Promise<Response>;

export class SisApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: SisRequestContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  enrollStudent(body: EnrollStudentRequest, idempotencyKey: string): Promise<StudentDocument> {
    return this.post<StudentDocument>("/api/v1/sis/students", body, idempotencyKey, true);
  }

  listStudents(query: { q?: string; status?: string; perPage?: number } = {}): Promise<StudentCollectionDocument> {
    const parameters = new URLSearchParams();
    if (query.q !== undefined) parameters.set("q", query.q);
    if (query.status !== undefined) parameters.set("status", query.status);
    if (query.perPage !== undefined) parameters.set("per_page", String(query.perPage));
    const suffix = parameters.size === 0 ? "" : `?${parameters.toString()}`;
    return this.request<StudentCollectionDocument>(`/api/v1/sis/students${suffix}`, { method: "GET" });
  }

  getStudent(studentId: UUID): Promise<StudentDocument> {
    return this.request<StudentDocument>(`/api/v1/sis/students/${studentId}`, { method: "GET" });
  }

  getAcademicStructure(): Promise<AcademicStructureDocument> {
    return this.request<AcademicStructureDocument>("/api/v1/academics/structure", { method: "GET" });
  }

  getPortalView(): Promise<SisPortalViewDocument> {
    return this.request<SisPortalViewDocument>("/api/v1/sis/portal", { method: "GET" });
  }

  getGuardianStudentRecords(studentId: UUID, page = 1): Promise<GuardianStudentRecordsDocument> {
    return this.request<GuardianStudentRecordsDocument>(`/api/v1/sis/portal/students/${encodeURIComponent(studentId)}/records?page=${page}`, { method: "GET", cache: "no-store" });
  }

  linkSisPortalIdentity(body: LinkSisPortalIdentityRequest, idempotencyKey: string): Promise<SisPortalIdentityDocument> {
    return this.post<SisPortalIdentityDocument>("/api/v1/sis/portal-identities", body, idempotencyKey);
  }

  listHouseholds(query: { q?: string; perPage?: number } = {}): Promise<HouseholdCollectionDocument> {
    const parameters = new URLSearchParams();
    if (query.q !== undefined) parameters.set("q", query.q);
    if (query.perPage !== undefined) parameters.set("per_page", String(query.perPage));
    const suffix = parameters.size === 0 ? "" : `?${parameters.toString()}`;
    return this.request<HouseholdCollectionDocument>(`/api/v1/sis/households${suffix}`, { method: "GET" });
  }

  listHouseholdTransfers(status: "pending" | "approved" | "rejected" = "pending"): Promise<StudentHouseholdTransferCollectionDocument> {
    return this.request<StudentHouseholdTransferCollectionDocument>(`/api/v1/sis/household-transfers?status=${status}`, { method: "GET" });
  }

  requestHouseholdTransfer(
    studentId: UUID,
    body: RequestStudentHouseholdTransfer,
    idempotencyKey: string,
  ): Promise<StudentHouseholdTransferDocument> {
    return this.post<StudentHouseholdTransferDocument>(`/api/v1/sis/students/${studentId}/household-transfers`, body, idempotencyKey);
  }

  decideHouseholdTransfer(
    transferId: UUID,
    body: { decision: "approved" | "rejected"; decision_reason?: string | null },
  ): Promise<StudentHouseholdTransferDocument> {
    return this.post<StudentHouseholdTransferDocument>(`/api/v1/sis/household-transfers/${transferId}/decision`, body);
  }

  listDuplicateCases(status: "pending" | "canonicalized" | "not_duplicate" = "pending"): Promise<StudentDuplicateCaseCollectionDocument> {
    return this.request<StudentDuplicateCaseCollectionDocument>(`/api/v1/sis/duplicate-cases?status=${status}`, { method: "GET" });
  }

  requestDuplicateReview(body: RequestStudentDuplicateReview, idempotencyKey: string): Promise<StudentDuplicateCaseDocument> {
    return this.post<StudentDuplicateCaseDocument>("/api/v1/sis/duplicate-cases", body, idempotencyKey);
  }

  decideDuplicateReview(
    caseId: UUID,
    body: { decision: "canonicalize" | "not_duplicate"; decision_reason?: string | null },
  ): Promise<StudentDuplicateCaseDocument> {
    return this.post<StudentDuplicateCaseDocument>(`/api/v1/sis/duplicate-cases/${caseId}/decision`, body);
  }

  requestProfileCorrection(
    studentId: UUID,
    body: RequestStudentProfileCorrection,
    idempotencyKey: string,
  ): Promise<StudentProfileCorrectionDocument> {
    return this.post<StudentProfileCorrectionDocument>(
      `/api/v1/sis/students/${studentId}/profile-corrections`,
      body,
      idempotencyKey,
    );
  }

  decideProfileCorrection(
    correctionId: UUID,
    body: { decision: "approved" | "rejected"; decision_reason?: string | null },
  ): Promise<StudentProfileCorrectionDocument> {
    return this.post<StudentProfileCorrectionDocument>(
      `/api/v1/sis/profile-corrections/${correctionId}/decision`,
      body,
    );
  }

  promoteStudent(
    studentId: UUID,
    body: PromoteStudentRequest,
    idempotencyKey: string,
  ): Promise<StudentDocument> {
    return this.post<StudentDocument>(`/api/v1/sis/students/${studentId}/promotions`, body, idempotencyKey);
  }

  transferStudent(
    studentId: UUID,
    body: TransferStudentRequest,
    idempotencyKey: string,
  ): Promise<StudentDocument> {
    return this.post<StudentDocument>(`/api/v1/sis/students/${studentId}/transfers`, body, idempotencyKey);
  }

  withdrawStudent(
    studentId: UUID,
    body: CloseStudentLifecycleRequest,
    idempotencyKey: string,
  ): Promise<StudentDocument> {
    return this.post<StudentDocument>(`/api/v1/sis/students/${studentId}/withdrawals`, body, idempotencyKey);
  }

  graduateStudent(
    studentId: UUID,
    body: CloseStudentLifecycleRequest,
    idempotencyKey: string,
  ): Promise<StudentDocument> {
    return this.post<StudentDocument>(`/api/v1/sis/students/${studentId}/graduations`, body, idempotencyKey);
  }

  readmitStudent(
    studentId: UUID,
    body: TransferStudentRequest,
    idempotencyKey: string,
  ): Promise<StudentDocument> {
    return this.post<StudentDocument>(`/api/v1/sis/students/${studentId}/readmissions`, body, idempotencyKey);
  }

  recordMigrationRehearsal(body: MigrationRehearsalRequest): Promise<MigrationBatchDocument> {
    return this.post<MigrationBatchDocument>("/api/v1/sis/migration-rehearsals", body);
  }

  private async post<TResponse>(
    path: string,
    body: unknown,
    idempotencyKey?: string,
    requireAcademicSession = false,
  ): Promise<TResponse> {
    if (idempotencyKey !== undefined && (idempotencyKey.length < 16 || idempotencyKey.length > 180)) {
      throw new Error("Idempotency keys must contain between 16 and 180 characters.");
    }
    if (requireAcademicSession && this.context.academicSessionId === undefined) {
      throw new Error("Academic session context is required for enrollment.");
    }

    return this.request<TResponse>(path, {
      method: "POST",
      headers: idempotencyKey === undefined ? undefined : { "Idempotency-Key": idempotencyKey },
      body: JSON.stringify(body),
    });
  }

  private async request<TResponse>(path: string, init: RequestInit): Promise<TResponse> {
    const headers: Record<string, string> = {
      Accept: "application/vnd.api+json",
      "Content-Type": "application/json",
      Authorization: `Bearer ${this.context.accessToken}`,
      "X-Tenant-ID": this.context.tenantId,
      "X-Institution-ID": this.context.institutionId,
      "X-Campus-ID": this.context.campusId,
    };
    if (this.context.academicSessionId !== undefined) {
      headers["X-Academic-Session-ID"] = this.context.academicSessionId;
    }
    if (init.headers !== undefined) {
      Object.assign(headers, init.headers);
    }

    const response = await this.transport(`${this.baseUrl}${path}`, {
      ...init,
      headers,
    });

    if (!response.ok) {
      const failure = await response.json().catch(() => null) as {
        message?: string;
        errors?: Array<{ detail?: string; title?: string }>;
      } | null;
      const detail = failure?.errors?.[0]?.detail ?? failure?.errors?.[0]?.title ?? failure?.message;
      throw new Error(detail ?? `School API request failed with status ${response.status}.`);
    }

    return response.json() as Promise<TResponse>;
  }
}
