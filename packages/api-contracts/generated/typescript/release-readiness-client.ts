export type UUID = string;

export type ReleaseApiContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId?: UUID | null;
};

export type RecordReleaseMigrationRehearsalRequest = {
  rehearsal_key: string;
  source_system: string;
  source_checksum: string;
  mapping_version: string;
  source_row_count: number;
  target_row_count: number;
  control_count: number;
  passed_control_count: number;
  blocking_item_count: number;
  report_checksum: string;
  rollback_checkpoint_checksum: string;
  rehearsed_at: string;
};

export type RecordReleaseEvidenceRunRequest = {
  run_key: string;
  evidence_type:
    | "cross_tenant_security"
    | "runtime_acceptance"
    | "performance"
    | "accessibility"
    | "provider_resilience";
  environment: "rehearsal" | "staging" | "production_like";
  scenario_count: number;
  passed_scenario_count: number;
  critical_failure_count: number;
  foreign_tenant_access_count: number;
  p95_latency_ms?: number | null;
  result_checksum: string;
  executed_at: string;
};

export type RecordReleaseRestoreDrillRequest = {
  drill_key: string;
  backup_checksum: string;
  restore_environment_hash: string;
  measured_rpo_seconds: number;
  measured_rto_seconds: number;
  control_totals_match: boolean;
  verification_checksum: string;
  executed_by: UUID;
  restored_at: string;
};

export type SignOffReleaseUatRequest = {
  signoff_key: string;
  cohort:
    | "institution_administrator"
    | "teacher_examination"
    | "finance_admissions"
    | "student_guardian";
  journey_count: number;
  passed_journey_count: number;
  blocking_defect_count: number;
  evidence_checksum: string;
  signed_at: string;
};

export type PrepareReleaseCandidateRequest = {
  candidate_key: string;
  version: string;
  source_checksum: string;
  artifact_checksum: string;
  sbom_checksum: string;
  provenance_checksum: string;
  evidence_manifest_checksum: string;
  evidence_expires_at: string;
};

export type CreateReleaseCutoverPlanRequest = {
  plan_key: string;
  timezone: string;
  scheduled_at: string;
  read_only_window_minutes: number;
  pre_cutover_checkpoint_checksum: string;
  rollback_plan_checksum: string;
};

export type DecideProductionReleaseRequest = {
  decision_key: string;
  decision: "go" | "no_go";
  reason_code: string;
  evidence_checksum: string;
};

export type ReleaseCapabilities = {
  record_migration_rehearsal: boolean;
  record_evidence_run: boolean;
  verify_restore_drill: boolean;
  sign_uat: boolean;
  prepare_candidate: boolean;
  prepare_cutover: boolean;
  make_release_decision: boolean;
};

export type ReleaseEvidenceBoundary = {
  source_or_artifact_checksums_disclosed: false;
  actor_identity_hashes_disclosed: false;
  backup_or_restore_references_disclosed: false;
  command_or_rollback_checksums_disclosed: false;
  uat_evidence_checksums_disclosed: false;
  provider_or_infrastructure_secrets_disclosed: false;
};

export type ReleaseDocument<TType extends string, TAttributes> = {
  data: { type: TType; id: string; attributes: TAttributes };
};

export type ReleaseOverviewDocument = ReleaseDocument<"release_readiness_overviews", {
  role_scope: string;
  migration: { rehearsals: number; reconciled: number; blocking_items: number };
  assurance: { evidence_runs: number; passed_evidence_runs: number; passed_restore_drills: number };
  uat: { required_cohorts: number; signed_cohorts: number; blocking_defects: number };
  cutover: { candidates: number; approved_candidates: number; plans: number; go_decisions: number };
  runtime_gate: Record<string, "passed" | "pending_external">;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseMigrationDocument = ReleaseDocument<"release_migration_views", {
  role_scope: string;
  rehearsals: Array<{ id: UUID; source_system: string; mapping_version: string; source_row_count: number; target_row_count: number; control_count: number; passed_control_count: number; blocking_item_count: number; status: string; rehearsed_at: string; created_at: string }>;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseEvidenceDocument = ReleaseDocument<"release_evidence_views", {
  role_scope: string;
  runs: Array<{ id: UUID; evidence_type: string; environment: string; scenario_count: number; passed_scenario_count: number; critical_failure_count: number; foreign_tenant_access_count: number; p95_latency_ms: number | null; status: string; executed_at: string; created_at: string }>;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseRestoreDocument = ReleaseDocument<"release_restore_views", {
  role_scope: string;
  drills: Array<{ id: UUID; measured_rpo_seconds: number; measured_rto_seconds: number; control_totals_match: boolean; status: string; restored_at: string; created_at: string }>;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseUatDocument = ReleaseDocument<"release_uat_views", {
  role_scope: string;
  required_cohorts: number;
  signoffs: Array<{ id: UUID; cohort: string; journey_count: number; passed_journey_count: number; blocking_defect_count: number; status: string; signed_at: string; created_at: string }>;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseCandidatesDocument = ReleaseDocument<"release_candidate_views", {
  role_scope: string;
  candidates: Array<{ id: UUID; release_migration_rehearsal_id: UUID; version: string; status: string; evidence_expires_at: string; approved_at: string | null; created_at: string }>;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export type ReleaseCutoversDocument = ReleaseDocument<"release_cutover_views", {
  role_scope: string;
  plans: Array<{ id: UUID; release_candidate_id: UUID; timezone: string; scheduled_at: string; read_only_window_minutes: number; status: string; created_at: string }>;
  steps: Array<{ id: UUID; release_cutover_plan_id: UUID; sequence: number; step_type: string; rollback_trigger: string | null; status: string; completed_at: string | null }>;
  decisions: Array<{ id: UUID; release_candidate_id: UUID; release_cutover_plan_id: UUID; decision: string; reason_code: string; status: string; decided_at: string }>;
  live_cutover_trigger_available: false;
  evidence_boundary: ReleaseEvidenceBoundary;
  capabilities: ReleaseCapabilities;
}>;

export class ReleaseReadinessClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: ReleaseApiContext,
  ) {}

  getOverview() {
    return this.get<ReleaseOverviewDocument>("/api/v1/release/overview");
  }

  listMigrationRehearsals() {
    return this.get<ReleaseMigrationDocument>("/api/v1/release/migration-rehearsals");
  }

  listEvidenceRuns() {
    return this.get<ReleaseEvidenceDocument>("/api/v1/release/evidence-runs");
  }

  listRestoreDrills() {
    return this.get<ReleaseRestoreDocument>("/api/v1/release/restore-drills");
  }

  listUatSignoffs() {
    return this.get<ReleaseUatDocument>("/api/v1/release/uat-signoffs");
  }

  listCandidates() {
    return this.get<ReleaseCandidatesDocument>("/api/v1/release/candidates");
  }

  listCutoverPlans() {
    return this.get<ReleaseCutoversDocument>("/api/v1/release/cutover-plans");
  }

  recordMigrationRehearsal(input: RecordReleaseMigrationRehearsalRequest) {
    return this.post("/api/v1/release/migration-rehearsals", input);
  }

  recordEvidenceRun(input: RecordReleaseEvidenceRunRequest) {
    return this.post("/api/v1/release/evidence-runs", input);
  }

  recordRestoreDrill(input: RecordReleaseRestoreDrillRequest) {
    return this.post("/api/v1/release/restore-drills", input);
  }

  signOffUat(input: SignOffReleaseUatRequest) {
    return this.post("/api/v1/release/uat-signoffs", input);
  }

  prepareCandidate(rehearsalId: UUID, input: PrepareReleaseCandidateRequest) {
    return this.post(`/api/v1/release/migration-rehearsals/${rehearsalId}/candidates`, input);
  }

  createCutoverPlan(candidateId: UUID, input: CreateReleaseCutoverPlanRequest) {
    return this.post(`/api/v1/release/candidates/${candidateId}/cutover-plans`, input);
  }

  decideProductionRelease(
    candidateId: UUID,
    planId: UUID,
    input: DecideProductionReleaseRequest,
  ) {
    return this.post(
      `/api/v1/release/candidates/${candidateId}/cutover-plans/${planId}/decision`,
      input,
    );
  }

  private async get<T>(path: string): Promise<T> {
    const response = await fetch(`${this.baseUrl}${path}`, {
      headers: this.headers(),
    });

    if (!response.ok) {
      throw new Error(`Release readiness read failed with ${response.status}`);
    }

    return response.json() as Promise<T>;
  }

  private async post(path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method: "POST",
      headers: this.headers(true),
      body: JSON.stringify(body),
    });

    if (!response.ok) {
      throw new Error(`Release readiness request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }

  private headers(withContentType = false): Record<string, string> {
    return {
      authorization: `Bearer ${this.context.accessToken}`,
      accept: "application/vnd.api+json",
      ...(withContentType ? { "content-type": "application/json" } : {}),
      "x-tenant-id": this.context.tenantId,
      "x-institution-id": this.context.institutionId,
      ...(this.context.campusId ? { "x-campus-id": this.context.campusId } : {}),
    };
  }
}
