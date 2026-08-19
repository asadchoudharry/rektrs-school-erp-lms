import { AuthenticationClient } from "../packages/api-contracts/generated/typescript/authentication-client";
import {
  PlatformAdminClient,
  type PlatformOverview,
  type PlatformPlan,
  type PlatformProvisionedTenant,
  type PlatformProvisionTenantInput,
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
  provisionTenant: (input: PlatformProvisionTenantInput, idempotencyKey: string) => Promise<PlatformProvisionedTenant>;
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
    provisionTenant: async (input, idempotencyKey) => {
      assertConnected();
      return client.provisionTenant(input, idempotencyKey);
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
  };
}
