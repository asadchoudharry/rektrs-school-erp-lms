export type UUID = string;
type Hash = string;

export type WorkflowCenterContext = {
  accessToken: string;
  tenantId: UUID;
};

export class WorkflowCenterClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: WorkflowCenterContext,
  ) {}

  inbox(filters: {
    status?: string;
    source_domain?: string;
    priority?: string;
    per_page?: number;
  } = {}) {
    const query = new URLSearchParams(
      Object.entries(filters)
        .filter(([, value]) => value !== undefined)
        .map(([key, value]) => [key, String(value)]),
    );
    return this.request(`/api/v1/platform/workflows/inbox${query.size ? `?${query}` : ""}`);
  }

  stageDefinition(input: {
    definition_key: string;
    workflow_code: string;
    source_domain: string;
    version: number;
    step_count: number;
    approval_quorum: number;
    sla_minutes: number;
    definition_checksum: Hash;
  }) {
    return this.request("/api/v1/platform/workflows/definitions", input);
  }

  approveDefinition(definitionId: UUID, input: {
    approval_evidence_checksum: Hash;
    active_from: string;
  }) {
    return this.request(`/api/v1/platform/workflows/definitions/${definitionId}/approval`, input);
  }

  openTask(input: {
    task_key: string;
    definition_id: UUID;
    source_domain: string;
    source_type: string;
    source_reference_hash: Hash;
    subject_reference_hash: Hash;
    title_code: string;
    priority: "low" | "normal" | "high" | "critical";
    payload_checksum: Hash;
    assignment_key: string;
    role_key: string;
    assignee_reference_hash?: Hash | null;
    sla_due_at: string;
  }) {
    return this.request("/api/v1/platform/workflows/tasks", input);
  }

  delegateTask(taskId: UUID, input: {
    delegation_key: string;
    expected_version: number;
    requested_by_hash: Hash;
    delegate_reference_hash: Hash;
    scope_code: string;
    evidence_checksum: Hash;
    starts_at: string;
    expires_at: string;
  }) {
    return this.request(`/api/v1/platform/workflows/tasks/${taskId}/delegations`, input);
  }

  decideTask(taskId: UUID, input: {
    decision_key: string;
    expected_version: number;
    outcome: "approve" | "reject" | "return";
    reason_code: string;
    evidence_checksum: Hash;
    decided_at: string;
  }) {
    return this.request(`/api/v1/platform/workflows/tasks/${taskId}/decisions`, input);
  }

  escalateTask(taskId: UUID, input: {
    escalation_key: string;
    level: number;
    from_role_key: string;
    to_role_key: string;
    reason_code: string;
    evidence_checksum: Hash;
  }) {
    return this.request(`/api/v1/platform/workflows/tasks/${taskId}/escalations`, input);
  }

  completeTask(taskId: UUID, input: {
    decision_evidence_checksum: Hash;
    source_outcome_checksum: Hash;
    completed_at: string;
  }) {
    return this.request(`/api/v1/platform/workflows/tasks/${taskId}/completion`, input);
  }

  reconcile(input: {
    run_key: string;
    source_task_count: number;
    inbox_task_count: number;
    assigned_task_count: number;
    decision_count: number;
    terminal_task_count: number;
    overdue_task_count: number;
    control_count: number;
    passed_control_count: number;
    blocking_item_count: number;
    task_control_checksum: Hash;
    decision_control_checksum: Hash;
    sla_control_checksum: Hash;
    report_checksum: Hash;
    reconciled_at: string;
  }) {
    return this.request("/api/v1/platform/workflows/reconciliations", input);
  }

  private async request(path: string, body?: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method: body === undefined ? "GET" : "POST",
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`Workflow Center request failed with ${response.status}`);

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
