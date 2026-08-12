export type UUID = string;
type Hash = string;

export type AcademicYearRolloverContext = {
  accessToken: string;
  tenantId: UUID;
};

export class AcademicYearRolloverClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: AcademicYearRolloverContext,
  ) {}

  createPlan(input: {
    plan_key: string;
    source_academic_session_id: UUID;
    target_academic_session_id: UUID;
    academic_year_code: string;
    timezone: string;
    version: number;
    expected_student_count: number;
    expected_section_count: number;
    source_scope_checksum: Hash;
    target_structure_checksum: Hash;
    rollback_checkpoint_checksum: Hash;
  }) {
    return this.request("/api/v1/platform/academic-year-rollovers/plans", input);
  }

  recordReadiness(planId: UUID, input: {
    snapshot_key: string;
    expected_result_lock_count: number;
    observed_result_lock_count: number;
    open_finance_item_count: number;
    unresolved_attendance_item_count: number;
    structure_mapping_blocker_count: number;
    control_count: number;
    passed_control_count: number;
    result_control_checksum: Hash;
    finance_control_checksum: Hash;
    operations_control_checksum: Hash;
    report_checksum: Hash;
    assessed_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/readiness`, input);
  }

  recordDecision(planId: UUID, input: {
    decision_key: string;
    student_reference_hash: Hash;
    source_section_reference_hash: Hash;
    target_section_reference_hash?: Hash | null;
    decision: "promote" | "retain" | "graduate" | "transfer" | "withdraw";
    fee_carry_forward_minor: number;
    sequence: number;
    evidence_checksum: Hash;
    recorded_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/decisions`, input);
  }

  approve(planId: UUID, input: {
    decision_set_checksum: Hash;
    approval_evidence_checksum: Hash;
    approved_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/approval`, input);
  }

  recordChunk(planId: UUID, input: {
    chunk_key: string;
    sequence: number;
    source_row_count: number;
    target_row_count: number;
    promoted_count: number;
    retained_count: number;
    graduated_count: number;
    closed_count: number;
    ledger_debit_minor: number;
    ledger_credit_minor: number;
    source_checksum: Hash;
    target_checksum: Hash;
    prior_checkpoint_checksum: Hash;
    chunk_receipt_checksum: Hash;
    executed_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/chunks`, input);
  }

  reconcile(planId: UUID, input: {
    run_key: string;
    decision_count: number;
    source_row_count: number;
    target_row_count: number;
    ledger_debit_minor: number;
    ledger_credit_minor: number;
    control_count: number;
    passed_control_count: number;
    blocking_item_count: number;
    student_control_checksum: Hash;
    finance_control_checksum: Hash;
    operations_control_checksum: Hash;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/reconciliations`, input);
  }

  complete(planId: UUID, input: {
    reconciliation_report_checksum: Hash;
    completion_evidence_checksum: Hash;
    completed_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/completion`, input);
  }

  rollback(planId: UUID, input: {
    rollback_key: string;
    checkpoint_checksum: Hash;
    expected_restore_count: number;
    observed_restore_count: number;
    restore_checksum: Hash;
    requested_by_hash: Hash;
    verified_by_hash: Hash;
    evidence_checksum: Hash;
    rolled_back_at: string;
  }) {
    return this.request(`/api/v1/platform/academic-year-rollovers/plans/${planId}/rollback`, input);
  }

  private async request(path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method: "POST",
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`Academic year rollover request failed with ${response.status}`);

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
