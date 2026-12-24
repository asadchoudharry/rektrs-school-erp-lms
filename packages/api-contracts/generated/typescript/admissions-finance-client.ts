// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Money values are integer minor units; consumers must never submit floats.

export type UUID = string;
export type ISODate = string;

export type AdmissionsFinanceContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
  academicSessionId: UUID;
};

export type AdmissionsFinanceCapabilities = Partial<Record<
  | "submit_application"
  | "decide_application"
  | "publish_fee_plan"
  | "post_invoice"
  | "collect_payment"
  | "decide_concession"
  | "decide_refund"
  | "queue_receipt"
  | "manage_reminders"
  | "close_period"
  | "queue_export",
  boolean
>>;

export type PageMeta = { page: number; per_page: number; total: number; last_page: number };

export type AdmissionsOverviewDocument = {
  data: {
    type: "admissions_overviews";
    id: string;
    attributes: {
      role_scope: "institution";
      total: number;
      submitted_last_7_days: number;
      status_counts: Record<string, number>;
      source_counts: Record<string, number>;
      decision_ready: number;
      capabilities: AdmissionsFinanceCapabilities;
    };
  };
};

export type AdmissionApplicationListDocument = {
  data: Array<{
    type: "admission_applications";
    id: UUID;
    attributes: {
      id: UUID;
      application_number: string;
      applicant_name: string;
      date_of_birth: ISODate | null;
      guardian_name: string;
      source: string;
      status: string;
      score_basis_points: number | null;
      document_checklist: Array<{ code: string; status: string }>;
      submitted_at: string;
      decided_at: string | null;
      converted_student_id: UUID | null;
      class_code: string | null;
      class_name: string | null;
      events: Array<{ id: UUID; from_status: string | null; to_status: string; reason: string | null; occurred_at: string }>;
    };
  }>;
  meta: PageMeta;
};

export type FinanceOverviewDocument = {
  data: {
    type: "finance_overviews";
    id: string;
    attributes: {
      role_scope: "institution" | "guardian" | "student";
      family_accounts: number;
      invoices: number;
      billed_minor: number;
      open_minor: number;
      overdue_documents: number;
      collected_minor: number;
      pending_adjustments: number;
      capabilities: AdmissionsFinanceCapabilities;
    };
  };
};

export type FeePlanListDocument = {
  data: Array<{
    type: "fee_plans";
    id: UUID;
    attributes: {
      id: UUID; academic_class_id: UUID | null; name: string; code: string; currency: string;
      billing_frequency: string; status: string; version: number; published_at: string | null;
      created_at: string; assignment_count: number;
      lines: Array<{ id: UUID; fee_plan_id: UUID; fee_code: string; name: string; amount_minor: number; due_on: ISODate | null; refundable: boolean; optional: boolean }>;
    };
  }>;
  meta: PageMeta;
};

export type FamilyAccountSummary = {
  id: UUID;
  household_id: UUID | null;
  account_number: string;
  currency: string;
  status: string;
  display_name: string | null;
  invoice_count: number;
  billed_minor: number;
  open_minor: number;
  overdue_count: number;
  collected_minor: number;
  role_scope: "institution" | "guardian" | "student";
  students: Array<{ id: UUID; student_number: string; name: string; status: string }>;
};

export type FamilyAccountListDocument = {
  data: Array<{ type: "family_accounts"; id: UUID; attributes: FamilyAccountSummary }>;
  meta: PageMeta;
};

export type FamilyAccountDetailDocument = {
  data: {
    type: "family_account_details";
    id: UUID;
    attributes: FamilyAccountSummary & {
      credit_limit_minor: number;
      documents: Array<{
        id: UUID; student_id: UUID | null; document_number: string; document_type: string; currency: string;
        total_minor: number; open_minor: number; status: string; issued_on: ISODate; due_on: ISODate;
        lines: Array<{ id: UUID; finance_document_id: UUID; line_code: string; description: string; quantity_scaled: number; unit_amount_minor: number; discount_minor: number; tax_minor: number; line_total_minor: number }>;
      }>;
      payments: Array<{
        id: UUID; receipt_number: string; provider: string; channel: string; currency: string; amount_minor: number;
        unallocated_minor: number; status: string; received_at: string;
        allocations: Array<{ id: UUID; finance_payment_id: UUID; finance_document_id: UUID; amount_minor: number }>;
      }>;
      ledger_entries: Array<{ id: UUID; finance_document_id: UUID | null; entry_number: string; entry_type: string; debit_minor: number; credit_minor: number; currency: string; description: string; posted_at: string }>;
      capabilities: AdmissionsFinanceCapabilities;
    };
  };
};

export type FinanceAdjustmentViewDocument = {
  data: {
    type: "finance_adjustment_views";
    id: UUID;
    attributes: {
      role_scope: "institution";
      concessions: Array<{ id: UUID; family_account_id: UUID; finance_document_id: UUID | null; type: string; amount_minor: number; reason: string; status: string; created_at: string; account_number: string; display_name: string | null }>;
      refunds: Array<{ id: UUID; family_account_id: UUID; finance_payment_id: UUID; type: "refund"; amount_minor: number; reason: string; status: string; created_at: string; account_number: string; display_name: string | null }>;
      capabilities: AdmissionsFinanceCapabilities;
    };
  };
};

export type FinanceOperationViewDocument = {
  data: {
    type: "finance_operation_views";
    id: string;
    attributes: {
      role_scope: "institution";
      gateway_profiles: Array<{ id: UUID; provider: string; mode: string; status: string; allowed_currencies: string[]; capabilities: string[]; configuration_version: number; verified_at: string | null }>;
      reminder_campaigns: Array<{ id: UUID; name: string; channel: string; template_key: string; consent_basis: string; timezone: string; quiet_hours_start: string | null; quiet_hours_end: string | null; status: string; scheduled_for: string | null; created_at: string }>;
      accounting_periods: Array<{ id: UUID; period_code: string; starts_on: ISODate; ends_on: ISODate; currency: string; status: string; debit_control_minor: number; credit_control_minor: number; open_receivable_minor: number; close_requested_at: string | null; closed_at: string | null }>;
      export_jobs: Array<Record<string, unknown> & { id: UUID; status: string }>;
      receipt_jobs: Array<Record<string, unknown> & { id: UUID; finance_payment_id: UUID; status: string }>;
      capabilities: AdmissionsFinanceCapabilities;
    };
  };
};

export type SubmitAdmissionApplicationRequest = {
  admission_campaign_id?: UUID | null;
  academic_program_id?: UUID | null;
  academic_class_id?: UUID | null;
  number_sequence_id: UUID;
  period_key: string;
  applicant_name: string;
  date_of_birth: ISODate;
  guardian_name: string;
  guardian_email?: string | null;
  guardian_phone: string;
  source?: "online" | "walk_in" | "referral" | "campaign" | "import";
  document_checklist?: Array<{
    code: string;
    status: "missing" | "received" | "verified";
  }>;
};

export type TransitionAdmissionApplicationRequest = {
  status:
    | "under_review"
    | "interview"
    | "waitlisted"
    | "offered"
    | "rejected"
    | "accepted"
    | "expired"
    | "withdrawn";
  score_basis_points?: number | null;
  reason?: string | null;
  evidence?: Record<string, unknown>;
};

export type ConvertAcceptedAdmissionRequest = {
  student_number_sequence_id: UUID;
  household_number_sequence_id: UUID;
  family_account_number_sequence_id: UUID;
  period_key: string;
  student_given_name: string;
  student_middle_name?: string | null;
  student_family_name?: string | null;
  guardian_given_name: string;
  guardian_family_name?: string | null;
  guardian_relationship: string;
  guardian_financial_responsibility?: boolean;
  guardian_can_pick_up?: boolean;
  primary_language?: string | null;
  academic_section_id: UUID;
  admitted_on: ISODate;
  roll_number?: string | null;
};

export type PublishFeePlanRequest = {
  operation: "stage" | "publish";
  academic_class_id?: UUID | null;
  name: string;
  code: string;
  currency: string;
  billing_frequency: "one_time" | "monthly" | "term" | "annual" | "custom";
  version?: number;
  lines: Array<{
    fee_code: string;
    name: string;
    amount_minor: number;
    due_on?: ISODate | null;
    refundable?: boolean;
    optional?: boolean;
    tax_profile?: Record<string, unknown> | null;
  }>;
};

export type PostFamilyInvoiceRequest = {
  student_id?: UUID | null;
  admission_application_id?: UUID | null;
  number_sequence_id: UUID;
  period_key: string;
  currency: string;
  issued_on: ISODate;
  due_on: ISODate;
  lines: Array<{
    fee_plan_line_id?: UUID | null;
    line_code: string;
    description: string;
    quantity_scaled?: number;
    unit_amount_minor: number;
    discount_minor?: number;
    tax_minor?: number;
  }>;
};

export type RecordFamilyPaymentRequest = {
  number_sequence_id: UUID;
  period_key: string;
  provider: string;
  provider_reference?: string | null;
  channel: "cash" | "bank" | "card" | "cheque" | "gateway" | "wallet" | "offline_proof";
  currency: string;
  amount_minor: number;
  received_at?: string | null;
  allocations?: Array<{
    finance_document_id: UUID;
    amount_minor: number;
  }>;
};

export type AssignFeePlanRequest = {
  family_account_id: UUID;
  student_id?: UUID | null;
  assignment_key: string;
  assigned_on: ISODate;
  starts_on: ISODate;
  ends_on?: ISODate | null;
  next_due_on?: ISODate | null;
  policy_reference?: string | null;
};

export type BulkAssignFeePlanRequest = {
  assignments: AssignFeePlanRequest[];
};

export type QueueFinanceReceiptRequest = {
  format: "pdf" | "thermal";
  locale?: "en" | "ur" | "ar";
  purpose: string;
};

export type CreateFeeReminderCampaignRequest = {
  name: string;
  channel: "email" | "sms" | "whatsapp" | "push";
  template_key: string;
  consent_basis: "contract" | "legitimate_interest" | "explicit_consent";
  audience_filters?: Record<string, unknown>;
  timezone: string;
  quiet_hours_start?: string | null;
  quiet_hours_end?: string | null;
  scheduled_for: string;
};

export type QueueFinanceExportRequest = {
  export_type:
    | "family_ledger"
    | "receivables"
    | "payments"
    | "gateway_reconciliation"
    | "accounting_period";
  format: "csv" | "xlsx" | "pdf";
  purpose: string;
  filters?: Record<string, unknown>;
};

type HttpTransport = (input: string, init: RequestInit) => Promise<Response>;

export class AdmissionsFinanceApiClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: AdmissionsFinanceContext,
    private readonly transport: HttpTransport = (input, init) => globalThis.fetch(input, init),
  ) {}

  getAdmissionsOverview(): Promise<AdmissionsOverviewDocument> {
    return this.request("GET", "/api/v1/admissions/overview");
  }

  getAdmissionApplications(input: { q?: string; status?: string; source?: string; page?: number; perPage?: number } = {}): Promise<AdmissionApplicationListDocument> {
    return this.request("GET", this.withQuery("/api/v1/admissions/applications", {
      q: input.q, status: input.status, source: input.source, page: input.page, per_page: input.perPage,
    }));
  }

  getFinanceOverview(): Promise<FinanceOverviewDocument> {
    return this.request("GET", "/api/v1/finance/overview");
  }

  getFeePlans(input: { status?: string; page?: number; perPage?: number } = {}): Promise<FeePlanListDocument> {
    return this.request("GET", this.withQuery("/api/v1/finance/fee-plans", { status: input.status, page: input.page, per_page: input.perPage }));
  }

  getFamilyAccounts(input: { q?: string; status?: string; page?: number; perPage?: number } = {}): Promise<FamilyAccountListDocument> {
    return this.request("GET", this.withQuery("/api/v1/finance/family-accounts", { q: input.q, status: input.status, page: input.page, per_page: input.perPage }));
  }

  getFamilyAccount(accountId: UUID): Promise<FamilyAccountDetailDocument> {
    return this.request("GET", `/api/v1/finance/family-accounts/${accountId}`);
  }

  getFinanceAdjustments(): Promise<FinanceAdjustmentViewDocument> {
    return this.request("GET", "/api/v1/finance/adjustments");
  }

  getFinanceOperations(): Promise<FinanceOperationViewDocument> {
    return this.request("GET", "/api/v1/finance/operations");
  }

  submitAdmissionApplication(
    body: SubmitAdmissionApplicationRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    return this.request("POST", "/api/v1/admissions/applications", body, idempotencyKey);
  }

  transitionAdmissionApplication(
    applicationId: UUID,
    body: TransitionAdmissionApplicationRequest,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/admissions/applications/${applicationId}/transitions`,
      body,
    );
  }

  convertAcceptedAdmission(
    applicationId: UUID,
    body: ConvertAcceptedAdmissionRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/admissions/applications/${applicationId}/enrollment-conversions`,
      body,
      idempotencyKey,
    );
  }

  publishFeePlan(body: PublishFeePlanRequest): Promise<unknown> {
    this.assertMinorUnits(body.lines.map((line) => line.amount_minor));
    return this.request("POST", "/api/v1/finance/fee-plans", body);
  }

  postFamilyInvoice(
    accountId: UUID,
    body: PostFamilyInvoiceRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    this.assertMinorUnits([
      ...body.lines.flatMap((line) => [
        line.unit_amount_minor,
        line.discount_minor ?? 0,
        line.tax_minor ?? 0,
      ]),
    ]);
    return this.request(
      "POST",
      `/api/v1/finance/family-accounts/${accountId}/invoices`,
      body,
      idempotencyKey,
    );
  }

  recordFamilyPayment(
    accountId: UUID,
    body: RecordFamilyPaymentRequest,
    idempotencyKey: string,
  ): Promise<unknown> {
    this.assertMinorUnits([
      body.amount_minor,
      ...(body.allocations ?? []).map((allocation) => allocation.amount_minor),
    ]);
    return this.request(
      "POST",
      `/api/v1/finance/family-accounts/${accountId}/payments`,
      body,
      idempotencyKey,
    );
  }

  decideFeeConcession(concessionId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/finance/concessions/${concessionId}/decision`,
      { decision },
    );
  }

  decideFinanceRefund(refundId: UUID, decision: "approved" | "rejected"): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/finance/refunds/${refundId}/decision`,
      { decision },
    );
  }

  assignFeePlan(planId: UUID, body: AssignFeePlanRequest): Promise<unknown> {
    if (body.assignment_key.length < 16) {
      throw new Error("Assignment keys must contain at least 16 characters.");
    }
    return this.request("POST", `/api/v1/finance/fee-plans/${planId}/assignments`, body);
  }

  bulkAssignFeePlan(planId: UUID, body: BulkAssignFeePlanRequest): Promise<unknown> {
    if (body.assignments.length < 1 || body.assignments.length > 100) {
      throw new Error("Bulk fee assignments must contain between 1 and 100 rows.");
    }
    for (const assignment of body.assignments) {
      if (assignment.assignment_key.trim().length < 16 || assignment.assignment_key.length > 160) {
        throw new Error("Every bulk fee assignment requires a 16-160 character assignment key.");
      }
    }
    return this.request("POST", "/api/v1/finance/fee-plans/" + planId + "/bulk-assignments", body);
  }

  queueFinanceReceipt(paymentId: UUID, body: QueueFinanceReceiptRequest): Promise<unknown> {
    return this.request("POST", `/api/v1/finance/payments/${paymentId}/receipt-jobs`, body);
  }

  getFinanceReceiptArtifact(receiptJobId: UUID): Promise<Blob> {
    return this.requestBlob("GET", `/api/v1/finance/receipt-jobs/${receiptJobId}/artifact`);
  }

  createFeeReminderCampaign(body: CreateFeeReminderCampaignRequest): Promise<unknown> {
    return this.request("POST", "/api/v1/finance/reminder-campaigns", body);
  }

  decideFeeReminderCampaign(
    campaignId: UUID,
    decision: "approved" | "rejected",
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/finance/reminder-campaigns/${campaignId}/decision`,
      { decision },
    );
  }

  requestFinancePeriodClose(periodId: UUID): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/finance/accounting-periods/${periodId}/close-request`,
      {},
    );
  }

  decideFinancePeriodClose(
    periodId: UUID,
    decision: "approved" | "rejected",
  ): Promise<unknown> {
    return this.request(
      "POST",
      `/api/v1/finance/accounting-periods/${periodId}/close-decision`,
      { decision },
    );
  }

  queueFinanceExport(body: QueueFinanceExportRequest): Promise<unknown> {
    return this.request("POST", "/api/v1/finance/export-jobs", body);
  }

  private assertMinorUnits(values: number[]): void {
    if (values.some((value) => !Number.isSafeInteger(value) || value < 0)) {
      throw new Error("Money values must be non-negative safe integers in minor units.");
    }
  }

  private async request<T = unknown>(
    method: "GET" | "POST",
    path: string,
    body?: unknown,
    idempotencyKey?: string,
  ): Promise<T> {
    if (
      idempotencyKey !== undefined
      && (idempotencyKey.length < 16 || idempotencyKey.length > 180)
    ) {
      throw new Error("Idempotency keys must contain between 16 and 180 characters.");
    }
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json",
        "Content-Type": "application/json",
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
        "X-Academic-Session-ID": this.context.academicSessionId,
        ...(idempotencyKey === undefined ? {} : { "Idempotency-Key": idempotencyKey }),
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
      const error = await response.json().catch(() => null) as { message?: string } | null;
      throw new Error(error?.message ?? `Admissions/finance request failed with ${response.status}.`);
    }
    return response.json() as Promise<T>;
  }

  private async requestBlob(method: "GET", path: string): Promise<Blob> {
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/pdf",
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
        "X-Academic-Session-ID": this.context.academicSessionId,
      },
    });
    if (!response.ok) {
      const error = await response.json().catch(() => null) as { message?: string } | null;
      const failure = new Error(error?.message ?? `Receipt artifact request failed with ${response.status}.`) as Error & { status: number };
      failure.status = response.status;
      throw failure;
    }
    return response.blob();
  }

  private withQuery(path: string, values: Record<string, string | number | undefined>): string {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(values)) {
      if (value !== undefined && value !== "") query.set(key, String(value));
    }
    const encoded = query.toString();
    return encoded ? `${path}?${encoded}` : path;
  }
}
