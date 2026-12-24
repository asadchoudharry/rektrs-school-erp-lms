import type {
  StudentCareApiClient,
  StudentCareContext,
} from "../packages/api-contracts/generated/typescript/student-care-client";

export type ConnectedStudentCareRuntime = {
  client: StudentCareApiClient;
  context: StudentCareContext;
  baseUrl: string;
  expiresAt: string;
};

export function studentCareEvidenceHash(scope: string): Promise<string> {
  return crypto.subtle.digest("SHA-256", new TextEncoder().encode(`${scope}|${crypto.randomUUID()}`))
    .then((buffer) => Array.from(new Uint8Array(buffer)).map((byte) => byte.toString(16).padStart(2, "0")).join(""));
}
