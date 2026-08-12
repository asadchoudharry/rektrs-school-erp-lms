export type UUID = string;

export type AddonApiContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId?: UUID | null;
};

export type AddonSourceRequest = {
  source_key: string;
  bundle_checksum: string;
  license_evidence_checksum: string;
  module_count: 11;
};

export type AddonVersionRequest = {
  addon_code: string;
  version: string;
  archive_checksum: string;
  manifest_checksum: string;
  file_count: number;
};

export type AddonCompatibilityRequest = {
  profile_key: string;
  legacy_platform_version: string;
  target_release: string;
  database_contract_checksum: string;
  route_contract_checksum: string;
  permission_contract_checksum: string;
  dependency_contract_checksum: string;
};

export type AddonCapabilityMappingRequest = {
  mapping_key: string;
  legacy_capability_code: string;
  target_bounded_context: string;
  target_capability_code: string;
  mapping_checksum: string;
  decision: "map" | "retire" | "replace";
};

export type AddonConflictFindingRequest = {
  finding_key: string;
  conflict_type: "schema" | "route" | "permission" | "dependency" | "provider" | "ui";
  severity: "low" | "medium" | "high" | "critical";
  target_reference_hash: string;
  evidence_checksum: string;
  remediation_checksum?: string | null;
  status: "open" | "remediated" | "accepted";
};

export type AddonActivationRequest = {
  request_key: string;
  scope_checksum: string;
  impact_preview_checksum: string;
  rollback_plan_checksum: string;
  blocking_finding_count: number;
  evidence_expires_at: string;
};

export type AddonActivationApprovalRequest = {
  decision: "approve" | "reject";
  impact_preview_checksum: string;
  rollback_plan_checksum: string;
  evidence_checksum: string;
};

export type AddonUpgradeRehearsalRequest = {
  rehearsal_key: string;
  source_snapshot_checksum: string;
  target_snapshot_checksum: string;
  migration_plan_checksum: string;
  rollback_checkpoint_checksum: string;
  control_count: number;
  passed_control_count: number;
  blocking_item_count: number;
  executed_at: string;
};

export type AddonInstallationRequest = {
  installation_key: string;
  target_release: string;
  configuration_checksum: string;
  installed_at?: string | null;
};

export type AddonRuntimeEvidenceRequest = {
  evidence_key: string;
  environment: "rehearsal" | "staging" | "production_like";
  scenario_count: number;
  passed_scenario_count: number;
  foreign_tenant_access_count: number;
  evidence_checksum: string;
  verified_at: string;
};

export type AddonRollbackRequest = {
  receipt_key: string;
  checkpoint_checksum: string;
  result_checksum: string;
  requested_by: UUID;
  status: "verified" | "failed";
  recorded_at: string;
};

export type AddonReconciliationRequest = {
  reconciliation_key: string;
  snapshot_checksum: string;
  authorized_addon_count: 11;
  version_count: number;
  mapping_count: number;
  profile_count: number;
  rehearsal_count: number;
  installation_count: number;
  control_count: 24;
  passed_control_count: 24;
  blocking_item_count: 0;
  verified_at: string;
};

export class AddonCompatibilityClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: AddonApiContext,
  ) {}

  catalog(status?: string) {
    const query = status ? `?status=${encodeURIComponent(status)}` : "";
    return this.request(`/api/v1/platform/addons/catalog${query}`, "GET");
  }

  recordSource(input: AddonSourceRequest) {
    return this.post("/api/v1/platform/addons/sources", input);
  }

  recordVersion(sourceId: UUID, input: AddonVersionRequest) {
    return this.post(`/api/v1/platform/addons/sources/${sourceId}/versions`, input);
  }

  stageCompatibility(versionId: UUID, input: AddonCompatibilityRequest) {
    return this.post(`/api/v1/platform/addons/versions/${versionId}/compatibility-profiles`, input);
  }

  mapCapability(versionId: UUID, input: AddonCapabilityMappingRequest) {
    return this.post(`/api/v1/platform/addons/versions/${versionId}/capability-mappings`, input);
  }

  recordFinding(versionId: UUID, input: AddonConflictFindingRequest) {
    return this.post(`/api/v1/platform/addons/versions/${versionId}/conflict-findings`, input);
  }

  requestActivation(profileId: UUID, input: AddonActivationRequest) {
    return this.post(`/api/v1/platform/addons/compatibility-profiles/${profileId}/activation-requests`, input);
  }

  approveActivation(activationId: UUID, input: AddonActivationApprovalRequest) {
    return this.post(`/api/v1/platform/addons/activation-requests/${activationId}/approval`, input);
  }

  rehearseUpgrade(activationId: UUID, input: AddonUpgradeRehearsalRequest) {
    return this.post(`/api/v1/platform/addons/activation-requests/${activationId}/upgrade-rehearsals`, input);
  }

  recordInstallation(activationId: UUID, input: AddonInstallationRequest) {
    return this.post(`/api/v1/platform/addons/activation-requests/${activationId}/installations`, input);
  }

  recordRuntimeEvidence(installationId: UUID, input: AddonRuntimeEvidenceRequest) {
    return this.post(`/api/v1/platform/addons/installations/${installationId}/runtime-evidence`, input);
  }

  recordRollback(installationId: UUID, input: AddonRollbackRequest) {
    return this.post(`/api/v1/platform/addons/installations/${installationId}/rollback`, input);
  }

  reconcile(input: AddonReconciliationRequest) {
    return this.post("/api/v1/platform/addons/reconciliations", input);
  }

  private post(path: string, body: unknown) {
    return this.request(path, "POST", body);
  }

  private async request(path: string, method: "GET" | "POST", body?: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
        "x-institution-id": this.context.institutionId,
        ...(this.context.campusId ? { "x-campus-id": this.context.campusId } : {}),
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
      throw new Error(`Add-on compatibility request failed with ${response.status}`);
    }
    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
