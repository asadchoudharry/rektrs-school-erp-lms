import type {
  AnalyticsAiApiClient,
  IntelligenceContext,
} from "../packages/api-contracts/generated/typescript/analytics-ai-client";

export type ConnectedIntelligenceRuntime = {
  client: AnalyticsAiApiClient;
  context: IntelligenceContext;
  baseUrl: string;
  expiresAt: string;
};
