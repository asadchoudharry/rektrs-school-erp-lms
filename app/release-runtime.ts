import { ReleaseReadinessClient, type ReleaseApiContext } from "../packages/api-contracts/generated/typescript/release-readiness-client";

export type ReleaseRuntimeCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode?: string;
  tenantId: string;
  institutionId: string;
  campusId?: string;
};

export type ConnectedReleaseRuntime = {
  client: ReleaseReadinessClient;
  context: ReleaseApiContext;
  baseUrl: string;
  expiresAt: string;
};

export async function connectReleaseRuntime(credentials: ReleaseRuntimeCredentials): Promise<ConnectedReleaseRuntime> {
  const baseUrl = credentials.baseUrl.trim().replace(/\/+$/, "");
  if (!/^https:\/\//i.test(baseUrl) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(baseUrl)) {
    throw new Error("Use HTTPS for a deployed School API, or localhost for development.");
  }
  for (const [label, value] of [["tenant", credentials.tenantId], ["institution", credentials.institutionId]]) {
    if (!isUuid(value.trim())) throw new Error(`Enter a valid ${label} UUID.`);
  }
  if (credentials.campusId?.trim() && !isUuid(credentials.campusId.trim())) {
    throw new Error("Enter a valid campus UUID or leave it blank for tenant-level release governance.");
  }
  const response = await fetch(`${baseUrl}/api/v1/auth/tokens`, {
    method: "POST",
    headers: { Accept: "application/vnd.api+json", "Content-Type": "application/json" },
    body: JSON.stringify({
      email: credentials.email.trim().toLowerCase(),
      password: credentials.password,
      device_name: "school-erp-web-release-governance",
      tenant_id: credentials.tenantId.trim(),
      ...(credentials.mfaCode?.trim() ? { mfa_code: credentials.mfaCode.trim() } : {}),
    }),
  });
  const payload = await response.json().catch(() => null) as {
    data?: { attributes?: { token?: string; expires_at?: string; tenant_id?: string } };
    message?: string;
  } | null;
  if (!response.ok || !payload?.data?.attributes?.token) {
    throw new Error(payload?.message ?? `School API sign-in failed with status ${response.status}.`);
  }
  if (payload.data.attributes.tenant_id !== credentials.tenantId.trim()) {
    throw new Error("The issued token does not match the selected tenant.");
  }
  const context: ReleaseApiContext = {
    accessToken: payload.data.attributes.token,
    tenantId: credentials.tenantId.trim(),
    institutionId: credentials.institutionId.trim(),
    campusId: credentials.campusId?.trim() || null,
  };
  return {
    baseUrl,
    context,
    client: new ReleaseReadinessClient(baseUrl, context),
    expiresAt: payload.data.attributes.expires_at ?? "",
  };
}

function isUuid(value: string): boolean {
  return /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(value);
}
