export type UUID = string;

export type PlatformSecurityContext = {
  accessToken: string;
  tenantId: UUID;
};

type Hash = string;

export class PlatformSecurityClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformSecurityContext,
  ) {}

  stageSecurityPolicyVersion(input: {
    policy_key: string;
    version: number;
    classification_catalog_checksum: Hash;
    retention_schedule_checksum: Hash;
    transfer_rules_checksum: Hash;
    minor_safety_checksum: Hash;
    effective_at?: string | null;
  }) {
    return this.request("POST", "/api/v1/platform/security/policy-versions", input);
  }

  approveSecurityPolicyVersion(policyVersionId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/security/policy-versions/${policyVersionId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  registerPrivacyRightsRequest(input: {
    request_key: string;
    subject_reference: string;
    request_type: "access" | "export" | "correct" | "delete" | "restrict" | "object";
    jurisdiction: "GDPR" | "UK_GDPR" | "CCPA" | "PDPL_SA" | "PDPA_PK";
    lawful_basis_code: string;
    identity_evidence_checksum: Hash;
    scope_checksum: Hash;
    received_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/security/privacy-rights-requests", input);
  }

  decidePrivacyRightsRequest(
    requestId: UUID,
    decision: "approve" | "reject",
    decisionEvidenceChecksum: Hash,
  ) {
    return this.request(
      "POST",
      `/api/v1/platform/security/privacy-rights-requests/${requestId}/decision`,
      { decision, decision_evidence_checksum: decisionEvidenceChecksum },
    );
  }

  requestEncryptionKeyRotation(input: {
    request_key: string;
    key_reference: string;
    scope_code: "tenant_data" | "object_storage" | "session_signing" | "provider_secrets" | "backup";
    current_version_checksum: Hash;
    target_version_checksum: Hash;
    dry_run_checksum: Hash;
    rollback_plan_checksum: Hash;
    expires_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/security/key-rotations", input);
  }

  approveEncryptionKeyRotation(keyRotationId: UUID, approvalEvidenceChecksum: Hash) {
    return this.request(
      "POST",
      `/api/v1/platform/security/key-rotations/${keyRotationId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  recordVendorSecurityAssessment(input: Record<string, unknown>) {
    return this.request("POST", "/api/v1/platform/security/vendor-assessments", input);
  }

  openSecurityFinding(input: Record<string, unknown>) {
    return this.request("POST", "/api/v1/platform/security/findings", input);
  }

  transitionSecurityFinding(findingId: UUID, input: Record<string, unknown>) {
    return this.request(
      "POST",
      `/api/v1/platform/security/findings/${findingId}/transitions`,
      input,
    );
  }

  recordComplianceAttestation(input: Record<string, unknown>) {
    return this.request("POST", "/api/v1/platform/security/attestations", input);
  }

  recordPlatformSecurityReconciliation(input: Record<string, unknown>) {
    return this.request("POST", "/api/v1/platform/security/reconciliations", input);
  }

  private async request(method: "POST", path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
      },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      throw new Error(`Platform security request failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown; meta?: { replayed?: boolean } }>;
  }
}
