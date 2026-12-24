import { ReleaseReadinessClient, type ReleaseApiContext } from "../packages/api-contracts/generated/typescript/release-readiness-client";
import type { SchoolSession } from "./school-session";

export type ConnectedReleaseRuntime = {
  client: ReleaseReadinessClient;
  context: ReleaseApiContext;
  baseUrl: string;
  expiresAt: string;
};

export function releaseRuntimeFromSchoolSession(session: SchoolSession): ConnectedReleaseRuntime {
  const context: ReleaseApiContext = {
    accessToken: session.accessToken,
    tenantId: session.tenantId,
    institutionId: session.institutionId,
    campusId: session.campusId,
  };

  return {
    baseUrl: session.baseUrl,
    context,
    client: new ReleaseReadinessClient(session.baseUrl, context),
    expiresAt: session.expiresAt,
  };
}
