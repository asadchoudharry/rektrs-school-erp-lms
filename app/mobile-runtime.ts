import { MobileFoundationClient, type MobileApiContext } from "../packages/api-contracts/generated/typescript/mobile-foundation-client";
import type { SchoolSession } from "./school-session";

export type ConnectedMobileRuntime = {
  client: MobileFoundationClient;
  context: MobileApiContext;
  baseUrl: string;
  expiresAt: string;
};

export function mobileRuntimeFromSchoolSession(session: SchoolSession): ConnectedMobileRuntime {
  const context: MobileApiContext = {
    accessToken: session.accessToken,
    tenantId: session.tenantId,
    institutionId: session.institutionId,
    campusId: session.campusId,
  };

  return {
    baseUrl: session.baseUrl,
    context,
    client: new MobileFoundationClient(session.baseUrl, context),
    expiresAt: session.expiresAt,
  };
}
