import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [controller, routes, gates, openapi, webClient, dartClient, runtime, schoolSession, sharedSessionModal, workspace, delivery, memory, audit] = await Promise.all([
  read("../apps/platform/app/Http/Controllers/Api/V1/Release/ReleaseReadinessQueryController.php"),
  read("../apps/platform/routes/api.php"),
  read("../apps/platform/app/Providers/AppServiceProvider.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/release-readiness-client.ts"),
  read("../apps/mobile/lib/api/generated/release_readiness_api.dart"),
  read("../app/release-runtime.ts"),
  read("../app/school-session.tsx"),
  read("../app/shared-school-session-modal.tsx"),
  read("../app/release-workspace.tsx"),
  read("../app/delivery-workspace.tsx"),
  read("../docs/project-memory.json"),
  read("../docs/FEATURE_COMPLETION_AUDIT.md"),
]);

const reads = [
  ["/api/v1/release/overview", "getReleaseReadinessOverview", "getOverview"],
  ["/api/v1/release/migration-rehearsals", "listReleaseMigrationRehearsals", "listMigrationRehearsals"],
  ["/api/v1/release/evidence-runs", "listReleaseEvidenceRuns", "listEvidenceRuns"],
  ["/api/v1/release/restore-drills", "listReleaseRestoreDrills", "listRestoreDrills"],
  ["/api/v1/release/uat-signoffs", "listReleaseUatSignoffs", "listUatSignoffs"],
  ["/api/v1/release/candidates", "listReleaseCandidates", "listCandidates"],
  ["/api/v1/release/cutover-plans", "listReleaseCutoverPlans", "listCutoverPlans"],
];

test("seven release reads stay aligned across Laravel, OpenAPI, TypeScript and Dart", () => {
  for (const [path, operation, method] of reads) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(webClient, new RegExp(`${method}\\(`));
    assert.match(dartClient, new RegExp(`${method}\\(`));
  }
  for (const method of ["overview", "migrations", "evidence", "restores", "uat", "candidates", "cutovers"]) {
    assert.match(routes, new RegExp(`ReleaseReadinessQueryController::class, '${method}'`));
  }
  assert.equal((openapi.match(/^      operationId:/gm) ?? []).length, 521);
  assert.equal((openapi.match(/^    get:/gm) ?? []).length, 128);
});

test("release reads are staff-only, tenant-scoped and permission gated", () => {
  for (const token of [
    "SisPortalIdentity", "TenantMembership", "Institution context is required for release evidence access",
    "Student and guardian portal identities cannot enumerate release evidence", "An active tenant membership is required",
  ]) assert.match(controller, new RegExp(token));
  for (const ability of [
    "release.overview.read", "release.migrations.read", "release.evidence.read", "release.restores.read",
    "release.uat.read", "release.candidates.read", "release.cutovers.read", "release.migrations.record",
    "release.restore.verify", "release.decisions.make",
  ]) assert.match(gates, new RegExp(ability.replaceAll(".", "\\.")));
  assert.match(controller, /where\('tenant_id', \$scope\['tenant_id'\]\)/);
});

test("release documents withhold checksum, actor, backup, command and provider secrets", () => {
  for (const boundary of [
    "source_or_artifact_checksums_disclosed", "actor_identity_hashes_disclosed",
    "backup_or_restore_references_disclosed", "command_or_rollback_checksums_disclosed",
    "uat_evidence_checksums_disclosed", "provider_or_infrastructure_secrets_disclosed",
  ]) assert.match(controller, new RegExp(`'${boundary}' => false`));
  for (const forbidden of [
    "source_checksum", "report_checksum", "result_checksum", "backup_checksum", "verification_checksum",
    "evidence_checksum", "command_checksum", "rollback_plan_checksum", "prepared_by_hash", "decided_by_hash",
  ]) assert.doesNotMatch(controller, new RegExp(`select\\(\\[[^\\]]*'${forbidden}'`, "s"));
});

test("connected release governance reuses the memory-only shared school session and never substitutes rehearsal rows", () => {
  assert.match(schoolSession, /school-erp-web-shared-session/);
  assert.match(schoolSession, /The issued token does not match the selected school/);
  assert.match(runtime, /releaseRuntimeFromSchoolSession\(session: SchoolSession\)/);
  assert.match(runtime, /accessToken: session\.accessToken/);
  assert.match(runtime, /tenantId: session\.tenantId/);
  assert.match(runtime, /institutionId: session\.institutionId/);
  assert.match(runtime, /campusId: session\.campusId/);
  assert.match(workspace, /useSchoolSession/);
  assert.match(workspace, /SharedSchoolSessionModal/);
  assert.match(workspace, /releaseRuntimeFromSchoolSession\(session\)/);
  assert.match(sharedSessionModal, /Context UUIDs are selected from the authenticated discovery response instead of being typed manually/);
  assert.doesNotMatch(runtime + schoolSession + workspace, /localStorage|sessionStorage|indexedDB/i);
  assert.doesNotMatch(workspace, /connectReleaseRuntime|ReleaseRuntimeCredentials|>Tenant UUID<|>Institution UUID<|Laravel API URL/);
  assert.match(workspace, /Promise\.allSettled/);
  assert.match(workspace, /Connected mode never substitutes rehearsal data/);
  assert.match(workspace, /This release view is not authorized/);
  assert.match(workspace, /Live cutover cannot be triggered from this review UI/);
  assert.doesNotMatch(workspace, /triggerLiveCutover|deployProduction|executeProductionMigration/);
});

test("delivery truth separates source-connected progress from operational acceptance", () => {
  assert.match(delivery, /404 operations · 76 reads/);
  assert.match(delivery, /9 source-connected verticals/);
  assert.match(workspace, /9 \/ 9/);
  assert.match(workspace, /0 \/ 9/);
  assert.match(memory, /"latest_verified_checkpoint": 72/);
  const registry = JSON.parse(memory);
  const setup = registry.modules.find((module) => module.id === "migration_release");
  assert.equal(registry.project.data_strategy.mode, "fresh_saas");
  assert.equal(registry.project.data_strategy.legacy_student_import, "disabled");
  assert.equal(registry.project.data_strategy.legacy_related_data_import, "disabled");
  assert.equal(setup.layers.read_api, "source_complete_fresh_platform_setup_owner_acceptance_pending");
  assert.equal(setup.layers.connected_ui, "source_connected_platform_fresh_setup_owner_acceptance_pending");
  assert.match(audit, /all nine indexed verticals have source-connected runtime adapters/);
  assert.match(audit, /zero modules have passed/);
});
