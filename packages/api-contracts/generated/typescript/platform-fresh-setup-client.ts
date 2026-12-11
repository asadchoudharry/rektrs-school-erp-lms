// Contract: packages/api-contracts/openapi.yaml — fresh platform setup operations.
export type FreshSetupStep = "owner_identity" | "academic_setup" | "launch_readiness";
export type FreshSetupStepRequest = {
  step_key: FreshSetupStep;
  evidence_checksum: string;
  evidence_summary?: Record<string, unknown>;
  completed_at: string;
};
export type NativeAcademicSetupInput = {
  session: { code: string; name: string; starts_on: string; ends_on: string };
  program: { code: string; name: string };
  classes: Array<{ code: string; name: string; sections: Array<{ code: string; name: string; capacity: number | null }> }>;
};
export type FreshSetupReceipt = {
  data: { id: string; status: string; step_key?: string; completed_at?: string; requested_at?: string; approved_at?: string | null };
  meta?: { replayed: boolean };
};

export class FreshSetupError extends Error {
  constructor(message: string, readonly status: number) {
    super(message);
    this.name = "FreshSetupError";
  }
}

export class PlatformFreshSetupClient {
  constructor(private readonly baseUrl: string, private readonly accessToken: string) {}

  inviteOwner(tenantId: string, input: { invitation_key: string; email: string; expires_at: string }) {
    return this.post(tenantId, "/owner-invitations", input) as Promise<{ data: { id: string; status: string }; meta: { replayed: boolean; invitation_token: string | null } }>;
  }

  configureAcademics(tenantId: string, input: NativeAcademicSetupInput): Promise<FreshSetupReceipt> {
    return this.post(tenantId, "/academic-configuration", input);
  }

  verifyLaunch(tenantId: string): Promise<FreshSetupReceipt> {
    return this.post(tenantId, "/launch-preflight", {});
  }

  recordStep(tenantId: string, input: FreshSetupStepRequest) {
    return this.post(tenantId, "/steps", input);
  }

  requestActivation(tenantId: string, requestKey: string, readinessChecksum?: string) {
    return this.post(tenantId, "/activation-requests", {
      request_key: requestKey,
      ...(readinessChecksum ? { readiness_checksum: readinessChecksum } : {}),
    });
  }

  approveActivation(tenantId: string, requestId: string, evidenceChecksum?: string) {
    return this.post(tenantId, `/activation-requests/${encodeURIComponent(requestId)}/approval`, {
      approval_confirmed: true,
      ...(evidenceChecksum ? { approval_evidence_checksum: evidenceChecksum } : {}),
    });
  }

  private async post(tenantId: string, suffix: string, body: unknown): Promise<FreshSetupReceipt> {
    const response = await fetch(`${this.baseUrl}/api/v1/platform/tenants/${encodeURIComponent(tenantId)}/fresh-setup${suffix}`, {
      method: "POST",
      headers: { accept: "application/json", authorization: `Bearer ${this.accessToken}`, "content-type": "application/json" },
      body: JSON.stringify(body),
    });
    if (!response.ok) {
      const fallback = response.status === 401 ? "Your session expired. Sign in again."
        : response.status === 403 ? "Your platform role cannot perform this setup action."
        : response.status === 404 ? "The school or request is unavailable. Refresh its setup."
        : response.status === 409 || response.status === 422 ? "Setup evidence or state changed. Review the current setup before retrying."
        : "The setup request could not be confirmed. Refresh before retrying the same request.";
      let message = fallback;
      if (response.status === 422) {
        const document: unknown = await response.json().catch(() => null);
        if (document && typeof document === "object" && "errors" in document && document.errors && typeof document.errors === "object") {
          const allowed = ["step_key", "evidence_checksum", "completed_at", "email", "invitation_key", "invitation", "request_key", "readiness_checksum", "activation", "approval", "approval_evidence_checksum", "academic_setup", "launch_readiness", "session", "program", "classes"];
          const errors = Object.entries(document.errors).filter(([key]) => allowed.includes(key))
            .flatMap(([, value]) => Array.isArray(value) ? value.filter((item): item is string => typeof item === "string") : []);
          if (errors.length) message = errors.slice(0, 3).join(" ").slice(0, 600);
        }
      }
      throw new FreshSetupError(message, response.status);
    }
    return response.json() as Promise<FreshSetupReceipt>;
  }
}
