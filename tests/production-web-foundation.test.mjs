import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [
  schoolPage,
  shell,
  sis,
  overviews,
  styles,
  tokenScript,
  tokens,
  vite,
  dockerfile,
  webRoutes,
  apiRoutes,
  authenticationClient,
] = await Promise.all([
  "apps/platform/resources/js/pages/school-workspace.tsx",
  "apps/platform/resources/js/components/school-ui.tsx",
  "apps/platform/resources/js/features/sis-module.tsx",
  "apps/platform/resources/js/features/overview-modules.tsx",
  "apps/platform/resources/css/app.css",
  "apps/platform/scripts/generate-design-tokens.mjs",
  "packages/design-tokens/tokens.json",
  "apps/platform/vite.config.ts",
  "docker/platform/Dockerfile",
  "apps/platform/routes/web.php",
  "apps/platform/routes/api.php",
  "packages/api-contracts/generated/typescript/authentication-client.ts",
].map(read));

test("production School UI is an Inertia surface rather than the root review workspace", () => {
  assert.match(webRoutes, /\/school[\s\S]*school-workspace/);
  assert.match(schoolPage, /AuthenticationClient/);
  assert.match(schoolPage, /AppShell/);
  assert.doesNotMatch(schoolPage, /seedStudents|rehearsal rows/i);
  assert.doesNotMatch(schoolPage, /localStorage|sessionStorage/);
});

test("production UI consumes generated contracts and shared semantic design tokens", () => {
  assert.match(vite, /@contracts/);
  assert.match(dockerfile, /packages\/api-contracts\/generated\/typescript/);
  assert.match(dockerfile, /packages\/design-tokens/);
  assert.match(tokenScript, /tokens\.json/);
  assert.match(styles, /generated-tokens\.css/);
  assert.match(styles, /--color-surface-panel/);
  assert.match(tokens, /"surface"/);
  assert.match(tokens, /"text"/);
  assert.match(tokens, /"border"/);
});

test("school authentication discovers authorized context before tenant-bound token issuance", () => {
  assert.match(apiRoutes, /school-contexts[\s\S]*schoolContexts/);
  assert.match(authenticationClient, /discoverSchoolContexts/);
  assert.match(authenticationClient, /currency: string/);
  assert.match(schoolPage, /discoverSchoolContexts/);
  assert.match(schoolPage, /issueToken/);
  assert.match(schoolPage, /access_state === "ready"/);
});

test("major School modules use connected generated clients and truthful async states", () => {
  for (const client of [
    "SisApiClient",
    "AcademicOperationsApiClient",
    "AdmissionsFinanceApiClient",
    "LmsCommunicationsApiClient",
    "OperationsApiClient",
    "StudentCareApiClient",
    "AnalyticsAiApiClient",
    "MobileFoundationClient",
    "ReleaseReadinessClient",
  ]) {
    assert.ok((sis + overviews).includes(client), client);
  }
  assert.match(shell, /LoadingState/);
  assert.match(shell, /ErrorState/);
  assert.match(shell, /EmptyState/);
  assert.match(sis, /No learner records matched the active scope and search/);
});
