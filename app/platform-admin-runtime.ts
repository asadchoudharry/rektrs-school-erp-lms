import { AuthenticationClient } from "../packages/api-contracts/generated/typescript/authentication-client";
import { PlatformFreshSetupClient, type FreshSetupStepRequest, type FreshSetupReceipt, type NativeAcademicSetupInput } from "../packages/api-contracts/generated/typescript/platform-fresh-setup-client";
import {
  PlatformAdminClient,
  type PlatformOverview,
  type PlatformPlan,
  type PlatformTenant,
  type UUID,
} from "../packages/api-contracts/generated/typescript/platform-admin-client";

export type PlatformAdminCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode: string;
};

export type ConnectedPlatformAdminRuntime = {
  baseUrl: string;
  expiresAt: string;
  abilities: string[];
  overview: () => Promise<PlatformOverview>;
  tenants: (input?: { q?: string; status?: string; plan?: string; page?: number; limit?: number }) => Promise<{
    tenants: PlatformTenant[];
    meta: { page: number; limit: number; total: number; pages: number };
  }>;
  tenant: (tenantId: UUID) => Promise<PlatformTenant>;
  plans: () => Promise<PlatformPlan[]>;
  recordFreshSetupStep: (tenantId: UUID, input: FreshSetupStepRequest) => Promise<FreshSetupReceipt>;
  configureFreshAcademics: (tenantId: UUID, input: NativeAcademicSetupInput) => Promise<FreshSetupReceipt>;
  verifyFreshLaunch: (tenantId: UUID) => Promise<FreshSetupReceipt>;
  inviteFreshSchoolOwner: (tenantId: UUID, input: { invitation_key: string; email: string; expires_at: string }) => Promise<{ data: { id: string; status: string }; meta: { replayed: boolean; invitation_token: string | null } }>;
  requestFreshActivation: (tenantId: UUID, requestKey: string, readinessChecksum: string) => Promise<FreshSetupReceipt>;
  approveFreshActivation: (tenantId: UUID, requestId: UUID, evidenceChecksum: string) => Promise<FreshSetupReceipt>;
  disconnect: () => Promise<void>;
};

export async function connectPlatformAdminRuntime(
  credentials: PlatformAdminCredentials,
): Promise<ConnectedPlatformAdminRuntime> {
  const baseUrl = credentials.baseUrl.trim().replace(/\/+$/, "");
  if (!/^https:\/\//i.test(baseUrl) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(baseUrl)) {
    throw new Error("Use HTTPS for a deployed School API, or localhost for development.");
  }
  if (!credentials.email.trim() || !credentials.password || !credentials.mfaCode.trim()) {
    throw new Error("Platform email, password and MFA code are required.");
  }

  const authentication = new AuthenticationClient(baseUrl);
  const issued = await authentication.issueToken({
    email: credentials.email.trim().toLowerCase(),
    password: credentials.password,
    device_name: "school-erp-web-platform-admin",
    mfa_code: credentials.mfaCode.trim(),
  });

  if (issued.tenant_id !== null) {
    throw new Error("A tenant-bound token cannot open the global platform administration workspace.");
  }
  if (!issued.abilities.includes("platform:operator")) {
    throw new Error("The issued token is not authorized for platform administration.");
  }

  let accessToken: string | null = issued.token;
  const client = new PlatformAdminClient(baseUrl, { accessToken: issued.token });
  const freshSetup = new PlatformFreshSetupClient(baseUrl, issued.token);

  const assertConnected = () => {
    if (accessToken === null) {
      throw new Error("The platform administration session has been disconnected.");
    }
  };

  return {
    baseUrl,
    expiresAt: issued.expires_at,
    abilities: [...issued.abilities],
    overview: async () => {
      assertConnected();
      return client.overview();
    },
    tenants: async (input = {}) => {
      assertConnected();
      return client.tenants(input);
    },
    tenant: async (tenantId) => {
      assertConnected();
      return client.tenant(tenantId);
    },
    plans: async () => {
      assertConnected();
      return client.plans();
    },
    disconnect: async () => {
      const token = accessToken;
      if (token === null) return;
      try {
        await authentication.revokeCurrent(token);
      } finally {
        accessToken = null;
      }
    },
    inviteFreshSchoolOwner: async (tenantId, input) => {
      assertConnected();
      return freshSetup.inviteOwner(tenantId, input);
    },
    configureFreshAcademics: async (tenantId, input) => {
      assertConnected();
      return freshSetup.configureAcademics(tenantId, input);
    },
    verifyFreshLaunch: async (tenantId) => {
      assertConnected();
      return freshSetup.verifyLaunch(tenantId);
    },
    recordFreshSetupStep: async (tenantId, input) => {
      assertConnected();
      return freshSetup.recordStep(tenantId, input);
    },
    requestFreshActivation: async (tenantId, requestKey, checksum) => {
      assertConnected();
      return freshSetup.requestActivation(tenantId, requestKey, checksum);
    },
    approveFreshActivation: async (tenantId, requestId, checksum) => {
      assertConnected();
      return freshSetup.approveActivation(tenantId, requestId, checksum);
    },
  };
}
