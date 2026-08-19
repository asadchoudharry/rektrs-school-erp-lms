import { AuthenticationClient } from "../packages/api-contracts/generated/typescript/authentication-client";
import { PlatformAdminClient } from "../packages/api-contracts/generated/typescript/platform-admin-client";

export type PlatformAdminCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode: string;
};

export type ConnectedPlatformAdminRuntime = {
  client: PlatformAdminClient;
  baseUrl: string;
  expiresAt: string;
  abilities: string[];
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

  return {
    baseUrl,
    client: new PlatformAdminClient(baseUrl, { accessToken: issued.token }),
    expiresAt: issued.expires_at,
    abilities: [...issued.abilities],
  };
}
