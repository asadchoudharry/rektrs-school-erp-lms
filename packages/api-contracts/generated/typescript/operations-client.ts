// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Money values are integer minor units; inventory quantities are integers.

export type UUID = string;
export type ISODateTime = string;

export type StaffSelfServiceDocument = { data: { type: "staff_self_service"; id: UUID; attributes: {
 profile: { id: UUID; employee_number: string; display_name: string; department_code: string; designation_code: string; employment_type: string; status: string; joined_on: string };
 attendance: Array<{ id: UUID; attendance_on: string; status: string; late_minutes: number; worked_minutes: number | null }>;
 leave_requests: Array<{ id: UUID; leave_type: string; starts_on: string; ends_on: string; requested_minutes: number; balance_snapshot_minutes: number; status: string; decided_at: string | null }>;
 benefits: Array<{ id: UUID; benefit_code: string; starts_on: string; ends_on: string | null; employer_minor: number; employee_minor: number; currency: string; status: string }>;
 payslips: Array<{ id: UUID; period_key: string; currency: string; gross_minor: number; deduction_minor: number; net_minor: number; approved_at: string }>;
} } };

export type OperationsContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
};

export type RegisterEmployeeRequest = {
  user_id?: UUID | null;
  employee_number: string;
  display_name: string;
  department_code: string;
  designation_code: string;
  employment_type: "permanent" | "contract" | "part_time" | "volunteer";
  joined_on: string;
  contact_reference_hash?: string | null;
  document_bundle_checksum?: string | null;
  metadata?: Record<string, unknown>;
  event_key: string;
  evidence_checksum: string;
};

export type TransitionEmploymentLifecycleRequest = {
  event_key: string;
  to_status: "active" | "leave" | "suspended" | "offboarded";
  reason_code: string;
  evidence_checksum: string;
  occurred_at: ISODateTime;
};

export type PreparePayrollRunRequest = {
  run_key: string;
  input_checksum: string;
  entries: Array<{
    employee_id: UUID;
    gross_minor: number;
    deduction_minor: number;
    net_minor: number;
    earning_lines?: unknown[];
    deduction_lines?: unknown[];
    calculation_checksum: string;
  }>;
};

export type IssueLibraryLoanRequest = {
  borrower_type: "student" | "employee" | "external_member";
  borrower_id: UUID;
  loan_key: string;
  issued_at: ISODateTime;
  due_at: ISODateTime;
  condition_out_checksum: string;
};

export type ReturnLibraryLoanRequest = {
  returned_at: ISODateTime;
  fine_minor: number;
  condition_in_checksum: string;
  item_status: "available" | "damaged" | "lost" | "withdrawn";
};

export type RecordTransportBoardingEventRequest = {
  event_key: string;
  event_type: "boarded" | "alighted" | "missed" | "manual_override";
  source: "qr" | "rfid" | "nfc" | "gps" | "manual_review";
  stop_code: string;
  device_reference_hash: string;
  payload_checksum: string;
  occurred_at: ISODateTime;
};

export type AllocateHostelBedRequest = {
  student_id: UUID;
  allocation_key: string;
  bed_code: string;
  guardian_evidence_hash: string;
  check_in_at: ISODateTime;
};

export type RecordInventoryMovementRequest = {
  movement_key: string;
  movement_type: "receipt" | "issue" | "return" | "transfer_out" | "positive_adjustment" | "negative_adjustment";
  quantity: number;
  purpose_code: string;
  custodian_type?: "student" | "employee" | "department" | "class" | "store" | null;
  custodian_id?: UUID | null;
  evidence_checksum: string;
  posted_at?: ISODateTime | null;
};

export type RegisterFrontOfficeVisitRequest = {
  visit_key: string;
  visitor_reference_hash: string;
  contact_reference_hash?: string | null;
  purpose_code: string;
  host_user_id?: UUID | null;
  gate_pass_number: string;
  allowed_areas: string[];
  consent_basis: "legitimate_interest" | "explicit_consent" | "vital_interest";
  expected_at: ISODateTime;
  retention_expires_at: ISODateTime;
};

export type CreateRecruitmentApplicationRequest = {
  application_key: string;
  candidate_reference_hash: string;
  vacancy_code: string;
  document_bundle_checksum: string;
};

export type QueuePayrollBankExportRequest = {
  export_key: string;
  bank_profile_reference: string;
  format: "csv" | "xlsx" | "sif" | "bank_api";
  purpose: string;
  input_checksum: string;
};

export type CreateLibraryReservationRequest = {
  borrower_type: "student" | "employee" | "external_member";
  borrower_id: UUID;
  reservation_key: string;
};

export type PostLibraryFineEntryRequest = {
  entry_key: string;
  entry_type: "charge" | "waiver" | "payment";
  amount_minor: number;
  currency: string;
  reason_code: string;
  evidence_checksum: string;
};

export type RecordTransportLocationEventRequest = {
  transport_route_id?: UUID | null;
  event_key: string;
  provider: string;
  device_reference_hash: string;
  position_geohash: string;
  precision_meters: number;
  speed_kph?: number | null;
  payload_checksum: string;
  occurred_at: ISODateTime;
  retention_expires_at: ISODateTime;
};

export type CreateProcurementRequisitionRequest = {
  requisition_key: string;
  department_code: string;
  lines: Array<{ item_code: string; quantity: number; unit_price_minor: number }>;
  total_minor: number;
  currency: string;
  purpose: string;
  control_checksum: string;
};

export type RegisterServiceDeskTicketRequest = {
  ticket_key: string;
  requester_reference_hash: string;
  category: "it" | "facilities" | "transport" | "hostel" | "library" | "general";
  priority: "low" | "normal" | "high" | "critical";
  summary_checksum: string;
  assigned_to?: UUID | null;
  due_at?: ISODateTime | null;
  retention_expires_at: ISODateTime;
};

export type OperationsCapabilities = Record<string, boolean>;
export type OperationsPageMeta = { page: number; per_page: number; total: number; last_page: number };
export type OperationsDocument<T> = {
  data: { type: string; id: string; attributes: T };
  meta?: OperationsPageMeta;
};

export type OperationsOverviewDocument = OperationsDocument<{
  people: { active_employees: number; pending_leave: number; payroll_review: number };
  library: { catalog_items: number; loans_open: number; overdue: number };
  transport: { active_routes: number; active_vehicles: number; assigned_riders: number };
  hostel: { rooms: number; active_residents: number; pending_leave: number };
  inventory: { items: number; below_reorder: number; review_requisitions: number };
  front_office: { expected_today: number; on_campus: number; open_tickets: number };
  capabilities: OperationsCapabilities;
}>;

export type OperationsPeopleDocument = OperationsDocument<{
  employees: Array<{ id: UUID; employee_number: string; display_name: string; department_code: string; designation_code: string; employment_type: string; status: string; joined_on: string; ended_on: string | null }>;
  leave_requests: Array<{ id: UUID; employee_id: UUID; employee_name: string; leave_type: string; starts_on: string; ends_on: string; requested_minutes: number; balance_snapshot_minutes: number; status: string }>;
  benefit_enrollments: Array<{ id: UUID; employee_id: UUID; benefit_code: string; starts_on: string; ends_on: string | null; employer_minor: number; employee_minor: number; currency: string; status: string }>;
  payroll_runs: Array<{ id: UUID; payroll_period_id: UUID; run_key: string; status: string; gross_minor: number; deduction_minor: number; net_minor: number; employee_count: number; approved_at: string | null; created_at: string }>;
  bank_exports: Array<{ id: UUID; payroll_run_id: UUID; format: string; purpose: string; status: string; artifact_checksum: string | null; artifact_size_bytes: number | null; expires_at: string; completed_at: string | null; failure_code: string | null }>;
  capabilities: OperationsCapabilities;
}>;

export type OperationsLibraryDocument = OperationsDocument<{
  items: Array<{ id: UUID; accession_number: string; barcode: string; title: string; isbn: string | null; shelf_code: string | null; status: string; replacement_cost_minor: number }>;
  loans: Array<{ id: UUID; library_item_id: UUID; title: string; accession_number: string; borrower_type: string; borrower_id: UUID; issued_at: string; due_at: string; returned_at: string | null; status: string; fine_minor: number }>;
  reservations: Array<{ id: UUID; library_item_id: UUID; borrower_type: string; borrower_id: UUID; queue_position: number; status: string; reserved_at: string; ready_until: string | null }>;
  capabilities: OperationsCapabilities;
}>;

export type OperationsTransportDocument = OperationsDocument<{
  routes: Array<{ id: UUID; route_code: string; name: string; timezone: string; capacity: number; stops: unknown[] | string; status: string }>;
  vehicles: Array<{ id: UUID; vehicle_code: string; seat_capacity: number; inspection_due_on: string | null; status: string }>;
  assignments: Array<{ id: UUID; transport_route_id: UUID; student_id: UUID; student_number: string; given_name: string; family_name: string; pickup_stop_code: string; dropoff_stop_code: string; starts_on: string; ends_on: string | null; status: string }>;
  maintenance_orders: Array<{ id: UUID; transport_vehicle_id: UUID; maintenance_type: string; due_on: string; estimated_cost_minor: number; currency: string; status: string; completed_at: string | null }>;
  location_receipts: Array<{ id: UUID; transport_vehicle_id: UUID; transport_route_id: UUID | null; precision_meters: number; speed_kph: number | null; occurred_at: string; retention_expires_at: string; status: string }>;
  device_boundary: { mode: "ingestion_only"; raw_position_disclosed: false; device_reference_disclosed: false };
  capabilities: OperationsCapabilities;
}>;

export type OperationsHostelDocument = OperationsDocument<{
  rooms: Array<{ id: UUID; hostel_code: string; room_code: string; capacity: number; resident_policy: string; status: string }>;
  allocations: Array<{ id: UUID; hostel_room_id: UUID; student_id: UUID; student_number: string; given_name: string; family_name: string; bed_code: string; check_in_at: string; check_out_at: string | null; status: string }>;
  leave_requests: Array<{ id: UUID; hostel_allocation_id: UUID; student_id: UUID; student_number: string; given_name: string; family_name: string; departs_at: string; returns_at: string; status: string; decided_at: string | null }>;
  welfare_queue: Array<{ id: UUID; hostel_allocation_id: UUID; category: string; severity: string; status: string; retention_expires_at: string; closed_at: string | null }>;
  capabilities: OperationsCapabilities;
}>;

export type OperationsInventoryDocument = OperationsDocument<{
  items: Array<{ id: UUID; item_code: string; name: string; unit_code: string; store_code: string; quantity_on_hand: number; reorder_level: number; unit_cost_minor: number; status: string }>;
  movements: Array<{ id: UUID; inventory_item_id: UUID; movement_type: string; quantity: number; balance_after: number; purpose_code: string; custodian_type: string | null; posted_at: string }>;
  requisitions: Array<{ id: UUID; department_code: string; total_minor: number; currency: string; purpose: string; status: string; approved_at: string | null; created_at: string }>;
  assets: Array<{ id: UUID; inventory_item_id: UUID | null; asset_code: string; asset_class: string; acquisition_cost_minor: number; currency: string; acquired_on: string; status: string }>;
  capabilities: OperationsCapabilities;
}>;

export type OperationsFrontOfficeDocument = OperationsDocument<{
  visits: Array<{ id: UUID; purpose_code: string; gate_pass_number: string; allowed_areas: string[]; consent_basis: string; status: string; expected_at: string; checked_in_at: string | null; checked_out_at: string | null; retention_expires_at: string; host_name: string | null }>;
  service_tickets: Array<{ id: UUID; category: string; priority: string; status: string; assigned_to: UUID | null; due_at: string | null; resolved_at: string | null; retention_expires_at: string; created_at: string }>;
  privacy_boundary: { visitor_identity_disclosed: false; requester_identity_disclosed: false; service_summary_disclosed: false };
  capabilities: OperationsCapabilities;
}>;

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class OperationsApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: OperationsContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  getStaffSelfService(): Promise<StaffSelfServiceDocument> {
    return this.request("GET", "/api/v1/operations/me") as Promise<StaffSelfServiceDocument>;
  }

  getOverview(): Promise<OperationsOverviewDocument> {
    return this.request("GET", "/api/v1/operations/overview") as Promise<OperationsOverviewDocument>;
  }

  getPeople(query: { q?: string; page?: number; perPage?: number } = {}): Promise<OperationsPeopleDocument> {
    return this.request("GET", this.query("/api/v1/operations/people", query)) as Promise<OperationsPeopleDocument>;
  }

  getLibrary(query: { q?: string; page?: number; perPage?: number } = {}): Promise<OperationsLibraryDocument> {
    return this.request("GET", this.query("/api/v1/operations/library", query)) as Promise<OperationsLibraryDocument>;
  }

  getTransport(): Promise<OperationsTransportDocument> {
    return this.request("GET", "/api/v1/operations/transport") as Promise<OperationsTransportDocument>;
  }

  getHostel(): Promise<OperationsHostelDocument> {
    return this.request("GET", "/api/v1/operations/hostel") as Promise<OperationsHostelDocument>;
  }

  getInventory(query: { page?: number; perPage?: number } = {}): Promise<OperationsInventoryDocument> {
    return this.request("GET", this.query("/api/v1/operations/inventory", query)) as Promise<OperationsInventoryDocument>;
  }

  getFrontOffice(): Promise<OperationsFrontOfficeDocument> {
    return this.request("GET", "/api/v1/operations/front-office") as Promise<OperationsFrontOfficeDocument>;
  }

  registerEmployee(body: RegisterEmployeeRequest): Promise<unknown> {
    this.assertKey(body.event_key, "Employment event");
    this.assertHash(body.evidence_checksum, "Employment evidence");
    if (body.contact_reference_hash) this.assertHash(body.contact_reference_hash, "Contact reference");
    if (body.document_bundle_checksum) this.assertHash(body.document_bundle_checksum, "Document bundle");
    return this.request("POST", "/api/v1/operations/employees", body);
  }

  transitionEmployee(employeeId: UUID, body: TransitionEmploymentLifecycleRequest): Promise<unknown> {
    this.assertKey(body.event_key, "Employment event");
    this.assertHash(body.evidence_checksum, "Employment evidence");
    return this.request("POST", `/api/v1/operations/employees/${employeeId}/transitions`, body);
  }

  preparePayrollRun(periodId: UUID, body: PreparePayrollRunRequest): Promise<unknown> {
    this.assertKey(body.run_key, "Payroll run");
    this.assertHash(body.input_checksum, "Payroll input");
    if (body.entries.length === 0 || new Set(body.entries.map((entry) => entry.employee_id)).size !== body.entries.length) {
      throw new Error("Payroll requires at least one unique employee entry.");
    }
    body.entries.forEach((entry) => {
      [entry.gross_minor, entry.deduction_minor, entry.net_minor].forEach((value) => this.assertMinor(value));
      if (entry.gross_minor - entry.deduction_minor !== entry.net_minor) {
        throw new Error("Payroll net pay must equal gross pay minus deductions.");
      }
      this.assertHash(entry.calculation_checksum, "Payroll calculation");
    });
    return this.request("POST", `/api/v1/operations/payroll-periods/${periodId}/runs`, body);
  }

  decidePayrollRun(runId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/operations/payroll-runs/${runId}/decision`, { decision });
  }

  issueLibraryLoan(itemId: UUID, body: IssueLibraryLoanRequest): Promise<unknown> {
    this.assertKey(body.loan_key, "Library loan");
    this.assertHash(body.condition_out_checksum, "Item condition");
    if (new Date(body.due_at) <= new Date(body.issued_at)) throw new Error("Library due time must follow issue time.");
    return this.request("POST", `/api/v1/operations/library-items/${itemId}/loans`, body);
  }

  returnLibraryLoan(loanId: UUID, body: ReturnLibraryLoanRequest): Promise<unknown> {
    this.assertMinor(body.fine_minor);
    this.assertHash(body.condition_in_checksum, "Return condition");
    return this.request("POST", `/api/v1/operations/library-loans/${loanId}/return`, body);
  }

  recordTransportEvent(assignmentId: UUID, body: RecordTransportBoardingEventRequest): Promise<unknown> {
    this.assertKey(body.event_key, "Transport event");
    this.assertHash(body.device_reference_hash, "Device reference");
    this.assertHash(body.payload_checksum, "Transport payload");
    return this.request("POST", `/api/v1/operations/transport-assignments/${assignmentId}/events`, body);
  }

  allocateHostelBed(roomId: UUID, body: AllocateHostelBedRequest): Promise<unknown> {
    this.assertKey(body.allocation_key, "Hostel allocation");
    this.assertHash(body.guardian_evidence_hash, "Guardian evidence");
    return this.request("POST", `/api/v1/operations/hostel-rooms/${roomId}/allocations`, body);
  }

  recordInventoryMovement(itemId: UUID, body: RecordInventoryMovementRequest): Promise<unknown> {
    this.assertKey(body.movement_key, "Inventory movement");
    this.assertHash(body.evidence_checksum, "Inventory evidence");
    if (!Number.isSafeInteger(body.quantity) || body.quantity < 1) throw new Error("Inventory quantity must be a positive safe integer.");
    return this.request("POST", `/api/v1/operations/inventory-items/${itemId}/movements`, body);
  }

  registerFrontOfficeVisit(body: RegisterFrontOfficeVisitRequest): Promise<unknown> {
    this.assertKey(body.visit_key, "Visitor");
    this.assertHash(body.visitor_reference_hash, "Visitor reference");
    if (body.contact_reference_hash) this.assertHash(body.contact_reference_hash, "Visitor contact");
    if (body.allowed_areas.length === 0) throw new Error("A visitor requires at least one allowed area.");
    if (new Date(body.retention_expires_at) <= new Date(body.expected_at)) throw new Error("Visitor retention expiry must follow the expected visit.");
    return this.request("POST", "/api/v1/operations/front-office/visits", body);
  }

  transitionFrontOfficeVisit(
    visitId: UUID,
    toStatus: "checked_in" | "checked_out",
    evidenceChecksum: string,
  ): Promise<unknown> {
    this.assertHash(evidenceChecksum, "Visit evidence");
    return this.request("POST", `/api/v1/operations/front-office/visits/${visitId}/transitions`, {
      to_status: toStatus,
      evidence_checksum: evidenceChecksum,
    });
  }

  createRecruitmentApplication(body: CreateRecruitmentApplicationRequest): Promise<unknown> {
    this.assertKey(body.application_key, "Recruitment application");
    this.assertHash(body.candidate_reference_hash, "Candidate reference");
    this.assertHash(body.document_bundle_checksum, "Recruitment document bundle");
    return this.request("POST", "/api/v1/operations/recruitment-applications", body);
  }

  decideEmployeeLeave(leaveId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/operations/leave-requests/${leaveId}/decision`, { decision });
  }

  queuePayrollBankExport(runId: UUID, body: QueuePayrollBankExportRequest): Promise<unknown> {
    this.assertKey(body.export_key, "Payroll export");
    this.assertHash(body.input_checksum, "Payroll export input");
    if (!body.purpose.trim()) throw new Error("Payroll export requires a purpose.");
    return this.request("POST", `/api/v1/operations/payroll-runs/${runId}/bank-exports`, body);
  }

  reserveLibraryItem(itemId: UUID, body: CreateLibraryReservationRequest): Promise<unknown> {
    this.assertKey(body.reservation_key, "Library reservation");
    return this.request("POST", `/api/v1/operations/library-items/${itemId}/reservations`, body);
  }

  postLibraryFineEntry(loanId: UUID, body: PostLibraryFineEntryRequest): Promise<unknown> {
    this.assertKey(body.entry_key, "Library fine entry");
    this.assertHash(body.evidence_checksum, "Library fine evidence");
    if (!Number.isSafeInteger(body.amount_minor) || body.amount_minor === 0) {
      throw new Error("Library fine entries require a non-zero safe integer amount.");
    }
    if (body.entry_type === "charge" && body.amount_minor < 0) throw new Error("Fine charges must be positive.");
    if (body.entry_type !== "charge" && body.amount_minor > 0) throw new Error("Fine credits must be negative.");
    return this.request("POST", `/api/v1/operations/library-loans/${loanId}/fine-entries`, body);
  }

  recordTransportLocation(vehicleId: UUID, body: RecordTransportLocationEventRequest): Promise<unknown> {
    this.assertKey(body.event_key, "Transport location event");
    this.assertHash(body.device_reference_hash, "Transport location device");
    this.assertHash(body.payload_checksum, "Transport location payload");
    if (!/^[0-9b-hjkmnp-z]{5,12}$/.test(body.position_geohash)) throw new Error("Invalid privacy-bounded geohash.");
    if (body.precision_meters < 10 || body.precision_meters > 5000) throw new Error("Location precision is outside policy.");
    if (new Date(body.retention_expires_at) <= new Date(body.occurred_at)) throw new Error("Location retention must follow occurrence.");
    return this.request("POST", `/api/v1/operations/transport-vehicles/${vehicleId}/location-events`, body);
  }

  decideHostelLeave(leaveId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/operations/hostel-leave-requests/${leaveId}/decision`, { decision });
  }

  createProcurementRequisition(body: CreateProcurementRequisitionRequest): Promise<unknown> {
    this.assertKey(body.requisition_key, "Procurement requisition");
    this.assertHash(body.control_checksum, "Procurement control");
    this.assertMinor(body.total_minor);
    const total = body.lines.reduce((sum, line) => {
      if (!Number.isSafeInteger(line.quantity) || line.quantity < 1) throw new Error("Procurement quantity must be a positive safe integer.");
      this.assertMinor(line.unit_price_minor);
      return sum + line.quantity * line.unit_price_minor;
    }, 0);
    if (total !== body.total_minor) throw new Error("Procurement line totals do not match the control total.");
    return this.request("POST", "/api/v1/operations/procurement-requisitions", body);
  }

  decideProcurementRequisition(requisitionId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request("POST", `/api/v1/operations/procurement-requisitions/${requisitionId}/decision`, { decision });
  }

  registerServiceDeskTicket(body: RegisterServiceDeskTicketRequest): Promise<unknown> {
    this.assertKey(body.ticket_key, "Service ticket");
    this.assertHash(body.requester_reference_hash, "Service requester");
    this.assertHash(body.summary_checksum, "Service summary");
    if (new Date(body.retention_expires_at) <= new Date()) throw new Error("Service ticket retention must be in the future.");
    return this.request("POST", "/api/v1/operations/service-desk/tickets", body);
  }

  private assertMinor(value: number): void {
    if (!Number.isSafeInteger(value) || value < 0) throw new Error("Money must use non-negative safe integer minor units.");
  }

  private assertKey(value: string, label: string): void {
    if (value.length < 16) throw new Error(`${label} keys must contain at least 16 characters.`);
  }

  private assertHash(value: string, label: string): void {
    if (!/^[a-f0-9]{64}$/.test(value)) throw new Error(`${label} must be a lowercase SHA-256 hash.`);
  }

  private query(path: string, values: { q?: string; page?: number; perPage?: number }): string {
    const params = new URLSearchParams();
    if (values.q?.trim()) params.set("q", values.q.trim());
    if (values.page) params.set("page", String(values.page));
    if (values.perPage) params.set("per_page", String(values.perPage));
    const query = params.toString();
    return query ? `${path}?${query}` : path;
  }

  private async request(method: "GET" | "POST", path: string, body?: unknown): Promise<unknown> {
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json",
        "Content-Type": "application/json",
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
      },
      ...(method === "POST" ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok) {
      const payload = await response.json().catch(() => null) as { message?: string } | null;
      throw new Error(payload?.message ?? `Operations request failed with ${response.status}.`);
    }
    return response.json();
  }
}
