export type UUID = string;

export type IdentityApiContext = {
  accessToken: string;
  tenantId: UUID;
  supportSessionToken?: string | null;
};

export type InvitedStaffRegistrationProofRequest = {
  tenant_id: UUID;
  invitation_id: UUID;
  invitation_token: string;
  email: string;
};

export type InvitedStaffRegistrationRequest =
  InvitedStaffRegistrationProofRequest & {
    name: string;
    password: string;
    email_proof: string;
  };

export type ExistingStaffInvitationRequest = InvitedStaffRegistrationProofRequest & {
  password: string;
  email_proof: string;
};

export class StaffInvitationRegistrationClient {
  constructor(private readonly baseUrl: string, private readonly transport: typeof fetch = fetch) {}

  requestEmailProof(input: InvitedStaffRegistrationProofRequest) {
    return this.request("/api/v1/auth/staff-invitations/proof", input);
  }

  register(input: InvitedStaffRegistrationRequest) {
    return this.request("/api/v1/auth/staff-invitations/register", input);
  }

  acceptExisting(input: ExistingStaffInvitationRequest) {
    return this.request("/api/v1/auth/staff-invitations/accept-existing", {
      tenant_id: input.tenant_id,
      invitation_id: input.invitation_id,
      invitation_token: input.invitation_token,
      email: input.email,
      password: input.password,
      email_proof: input.email_proof,
    });
  }

  private async request(path: string, body: unknown) {
    const response = await this.transport(`${this.baseUrl}${path}`, {
      method: "POST",
      headers: { "content-type": "application/json", accept: "application/json" },
      redirect: "error",
      body: JSON.stringify(body),
    });

    if (!response.ok) {
      throw new Error(`Staff invitation registration failed with ${response.status}`);
    }

    return response.json() as Promise<{ data: unknown }>;
  }
}

export type CreateTenantInvitationRequest = {
  invitation_key: string;
  email: string;
  role_key: string;
  permissions: string[];
  expires_at: string;
};

export type UpsertTenantRoleRequest = {
  role_key: string;
  name: string;
  permissions: string[];
  expected_version?: number | null;
};

export type RequestTenantSupportSessionRequest = {
  session_key: string;
  purpose_code:
    | "incident_response"
    | "data_repair"
    | "configuration_review"
    | "provider_diagnosis";
  scopes: Array<"tenant.read" | "tenant.write">;
  approval_evidence_checksum: string;
};

export class IdentityAccessClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: IdentityApiContext,
  ) {}

  createInvitation(input: CreateTenantInvitationRequest) {
    return this.request("POST", "/api/v1/identity/invitations", input);
  }

  acceptInvitation(invitationId: UUID, invitationToken: string) {
    return this.request(
      "POST",
      `/api/v1/identity/invitations/${invitationId}/accept`,
      { invitation_token: invitationToken },
    );
  }

  beginMfa(method: "totp" | "webauthn") {
    return this.request("POST", "/api/v1/identity/mfa/enrollments", { method });
  }

  verifyMfa(enrollmentId: UUID, challengeResponse: string) {
    return this.request(
      "POST",
      `/api/v1/identity/mfa/enrollments/${enrollmentId}/verify`,
      { challenge_response: challengeResponse },
    );
  }

  recoverMfa(enrollmentId: UUID, recoveryKey: string, recoveryCode: string) {
    return this.request(
      "POST",
      `/api/v1/identity/mfa/enrollments/${enrollmentId}/recover`,
      { recovery_key: recoveryKey, recovery_code: recoveryCode },
    );
  }

  upsertRole(input: UpsertTenantRoleRequest) {
    return this.request("PUT", "/api/v1/identity/roles", input);
  }

  assignRole(
    membershipId: UUID,
    input: { assignment_key: string; role_key: string; evidence_checksum: string },
  ) {
    return this.request(
      "POST",
      `/api/v1/identity/memberships/${membershipId}/role-assignments`,
      input,
    );
  }

  registerDomain(input: { domain_key: string; hostname: string }) {
    return this.request("POST", "/api/v1/identity/domains", input);
  }

  verifyDomain(domainId: UUID, verificationToken: string) {
    return this.request(
      "POST",
      `/api/v1/identity/domains/${domainId}/verification`,
      { verification_token: verificationToken },
    );
  }

  requestSupportSession(input: RequestTenantSupportSessionRequest) {
    return this.request("POST", "/api/v1/identity/support-sessions", input);
  }

  approveSupportSession(sessionId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/identity/support-sessions/${sessionId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  revokeSupportSession(sessionId: UUID) {
    return this.request(
      "POST",
      `/api/v1/identity/support-sessions/${sessionId}/revocation`,
      {},
    );
  }

  private async request(method: "POST" | "PUT", path: string, body: unknown) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        "x-tenant-id": this.context.tenantId,
        ...(this.context.supportSessionToken
          ? { "x-support-session": this.context.supportSessionToken }
          : {}),
      },
      body: JSON.stringify(body),
    });

    if (!response.ok) {
      throw new Error(`Identity access request failed with ${response.status}`);
    }

    return response.json() as Promise<{
      data: unknown;
      meta?: {
        replayed?: boolean;
        invitation_token?: string | null;
        activation_payload?: string;
        recovery_codes?: string[];
        verification_token?: string | null;
        session_token?: string | null;
      };
    }>;
  }
}
