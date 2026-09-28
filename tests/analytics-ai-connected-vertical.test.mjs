import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [routes, openapi, controller, provider, webClient, dartClient, schoolSession, sharedSessionModal, workspace, schoolShell, delivery, memory] = await Promise.all([
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../apps/platform/app/Http/Controllers/Api/V1/Intelligence/IntelligenceQueryController.php"),
  read("../apps/platform/app/Providers/AppServiceProvider.php"),
  read("../packages/api-contracts/generated/typescript/analytics-ai-client.ts"),
  read("../apps/mobile/lib/api/generated/analytics_ai_api.dart"),
  read("../app/school-session.tsx"),
  read("../app/shared-school-session-modal.tsx"),
  read("../app/analytics-ai-workspace.tsx"),
  read("../app/school-app-shell.tsx"),
  read("../app/delivery-data.ts"),
  read("../docs/project-memory.json"),
]);

const reads = [
  "/api/v1/intelligence/overview", "/api/v1/intelligence/analytics", "/api/v1/intelligence/risk-signals",
  "/api/v1/intelligence/ai-governance", "/api/v1/extensions/catalog", "/api/v1/extensions/installations",
  "/api/v1/credentials/status",
];

test("seven intelligence and extension reads stay in route, OpenAPI and web/mobile parity", () => {
  for (const path of reads) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(webClient, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(dartClient, new RegExp(path.replaceAll("/", "\\/")));
  }
  for (const method of ["overview", "analytics", "riskSignals", "aiGovernance", "extensionCatalog", "extensionInstallations", "credentials"]) {
    assert.match(routes, new RegExp(`IntelligenceQueryController::class, '${method}'`));
  }
  assert.equal((openapi.match(/^    get:/gm) ?? []).length, 72);
  assert.equal((openapi.match(/^      operationId:/gm) ?? []).length, 397);
});

test("institutional intelligence is staff-only, institution/campus scoped and permission gated", () => {
  for (const token of [
    "Institution context is required", "Campus context is required", "SisPortalIdentity", "TenantMembership",
    "Student and guardian portal identities cannot enumerate institutional intelligence", "An active tenant membership is required",
  ]) assert.match(controller, new RegExp(token));
  for (const permission of [
    "intelligence.overview.read", "analytics.metrics.read", "intelligence.risk_signals.read",
    "intelligence.ai_governance.read", "extensions.catalog.read", "extensions.installations.read", "credentials.status.read",
  ]) assert.match(provider, new RegExp(permission.replaceAll(".", "\\.")));
  assert.match(controller, /where\('signals\.institution_id', \$scope\['institution_id'\]\)/);
  assert.match(controller, /where\('signals\.campus_id', \$scope\['campus_id'\]\)/);
});

test("read selections withhold learner identity, protected factors, raw AI and checksum material", () => {
  for (const forbidden of [
    "signals.student_id", "signals.factor_evidence", "signals.evidence_checksum", "profiles.system_prompt_hash",
    "profiles.output_schema_hash", "runs.input_checksum", "runs.response_checksum", "runs.provider_request_id_hash",
    "packages.manifest_checksum", "packages.signature_checksum", "installations.configuration_checksum",
    "credentials.subject_reference_hash", "credentials.achievement_reference_hash", "credentials.proof_checksum",
  ]) assert.doesNotMatch(controller, new RegExp(`select\\(\\[[^\\]]*${forbidden.replaceAll(".", "\\.")}`, "s"));
  for (const boundary of ["direct_identity_disclosed", "protected_attributes_disclosed", "raw_ai_content_disclosed", "manifest_checksum_disclosed", "proof_disclosed"]) {
    assert.match(controller, new RegExp(`${boundary}'.*false`));
  }
});

test("connected intelligence reuses the memory-only shared school session and never substitutes rehearsal records", () => {
  assert.match(schoolSession, /school-erp-web-shared-session/);
  assert.match(schoolSession, /The issued token does not match the selected school/);
  assert.doesNotMatch(schoolSession, /localStorage|sessionStorage|indexedDB/);
  assert.match(sharedSessionModal, /Context UUIDs are selected from the authenticated discovery response instead of being typed manually/);
  assert.match(workspace, /useSchoolSession/);
  assert.doesNotMatch(workspace, /connectIntelligenceRuntime/);
  assert.match(workspace, /No rehearsal records are substituted in connected mode/);
  assert.match(workspace, /Promise\.allSettled/);
  assert.match(workspace, /This view is not authorized/);
  assert.match(workspace, /Students and guardians cannot open institutional intelligence/);
  assert.match(workspace, /No raw prompt, response or provider request ID/);
  assert.match(schoolShell, /<AnalyticsAiWorkspace activeModule=\{route\.id\}/);
});

test("connected decisions use governed APIs and reload server truth", () => {
  for (const method of ["reviewLearnerRiskSignal", "decideExtensionPackage", "decideExtensionInstallation"]) {
    assert.match(webClient, new RegExp(`${method}\\(`));
    assert.match(workspace, new RegExp(`client\\.${method}\\(`));
  }
  assert.match(workspace, /await onRefresh\(\)/);
  assert.match(workspace, /capabilities\.review_signal/);
  assert.match(workspace, /capabilities\.approve_installation/);
});

test("delivery truth and compact memory mark intelligence as source-connected", () => {
  assert.match(delivery, /Analytics, AI & extensions[\s\S]*readApi: "Implemented"[\s\S]*connectedUi: "Partial"/);
  assert.match(delivery, /Seven role-scoped intelligence reads/);
  assert.match(memory, /"latest_verified_checkpoint": 67/);
  assert.match(memory, /"id": "analytics_extensions"[\s\S]*"read_api": "source_complete_vertical"[\s\S]*"connected_ui": "source_connected_partial"/);
});
