import type {
  OperationsApiClient,
  OperationsContext,
} from "../packages/api-contracts/generated/typescript/operations-client";

export type ConnectedOperationsRuntime = {
  client: OperationsApiClient;
  context: OperationsContext;
  baseUrl: string;
  expiresAt: string;
};
