import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [routes, openapi, controller, provider, webClient, dartClient, runtime, schoolSession, sharedSessionModal, workspace, shell, schoolShell, delivery, memory] = await Promise.all([
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../apps/platform/app/Http/Controllers/Api/V1/StudentCare/StudentCareQueryController.php"),
  read("../apps/platform/app/Providers/AppServiceProvider.php"),
  read("../packages/api-contracts/generated/typescript/student-care-client.ts"),
  read("../apps/mobile/lib/api/generated/student_care_api.dart"),
  read("../app/student-care-runtime.ts"),
  read("../app/school-session.tsx"),
  read("../app/shared-school-session-modal.tsx"),
  read("../app/student-care-workspace.tsx"),
  read("../app/platform-shell.tsx"),
  read("../app/school-app-shell.tsx"),
  read("../app/delivery-data.ts"),
  read("../docs/project-memory.json"),
]);

const reads = [
  "/api/v1/wellbeing/overview",
  "/api/v1/family-engagement/services",
  "/api/v1/family-engagement/consents",
  "/api/v1/campus-safety/readiness",
  "/api/v1/campus-safety/command-view",
  "/api/v1/wellbeing/support",
  "/api/v1/wellbeing/restricted-casework",
];

test("seven family, safety and wellbeing reads stay in route, OpenAPI and web/mobile parity", () => {
  for (const path of reads) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(webClient, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(dartClient, new RegExp(path.replaceAll("/", "\\/")));
  }
  for (const route of ["overview", "services", "consents", "readiness", "command-view", "support", "restricted-casework"]) {
    assert.match(routes, new RegExp(`Route::get\\('${route}'`));
  }
  assert.equal((openapi.match(/^    get:/gm) ?? []).length, 72);
  assert.equal((openapi.match(/^      operationId:/gm) ?? []).length, 397);
});

test("read controller binds portal identity to institution, campus and linked learners", () => {
  for (const token of ["Institution context is required", "Campus context is required", "SisPortalIdentity", "student_guardians", "student_reference_hashes", "The portal identity is not authorized for the selected campus"]) {
    assert.match(controller, new RegExp(token));
  }
  assert.match(controller, /where\('campus_id', \$campusId\)/);
  assert.match(controller, /where\('students\.institution_id', \$institutionId\)/);
  assert.match(controller, /authorize\(\$scope\['portal_scoped'\] \? 'sis\.portal\.self' : \$ability\)/);
});

test("explicit granular read permissions protect each non-portal document", () => {
  for (const permission of [
    "student_care.overview.read", "family_engagement.services.read", "family_engagement.consents.read",
    "campus_safety.readiness.read", "campus_safety.command.read", "wellbeing.support.read", "wellbeing.safeguarding",
  ]) assert.match(provider, new RegExp(permission.replaceAll(".", "\\.")));
  assert.match(controller, /Portal identities cannot enumerate restricted casework/);
  assert.match(controller, /Gate::forUser\(\$request->user\(\)\)->authorize\('wellbeing\.safeguarding'\)/);
});

test("minimum-disclosure selections exclude identities, narratives and evidence material", () => {
  for (const forbiddenSelect of [
    "guardian_reference_hash", "student_reference_hash", "subject_reference_hash", "person_reference_hash",
    "owner_reference_hash", "actor_hash", "summary_checksum", "note_checksum", "description_checksum",
    "evidence_checksum", "contact_tree_checksum", "route_map_checksum", "zone_roster_checksum",
  ]) {
    assert.doesNotMatch(controller, new RegExp(`select\\(\\[[^\\]]*['\"]${forbiddenSelect}['\"]`, "s"));
  }
  for (const boundary of ["clinical_narrative_disclosed", "safeguarding_narrative_disclosed", "actor_hashes_disclosed", "evidence_checksums_disclosed"]) {
    assert.match(controller, new RegExp(`${boundary}'.*false`));
  }
});

test("connected student-care authentication reuses the memory-only shared school session and fails closed", () => {
  assert.match(schoolSession, /school-erp-web-shared-session/);
  assert.match(schoolSession, /The issued token does not match the selected school/);
  assert.doesNotMatch(schoolSession, /localStorage|sessionStorage|indexedDB/);
  assert.match(sharedSessionModal, /Context UUIDs are selected from the authenticated discovery response instead of being typed manually/);
  assert.match(workspace, /useSchoolSession/);
  assert.doesNotMatch(workspace, /connectStudentCareRuntime/);
  assert.match(workspace, /No rehearsal records are substituted in connected mode/);
  assert.match(workspace, /never requests safeguarding or clinical narratives/);
  assert.match(workspace, /Portal identities can never enumerate safeguarding cases/);
  assert.match(workspace, /Promise\.allSettled/);
  assert.match(shell, /StudentCareWorkspace/);
  assert.match(schoolShell, /<StudentCareWorkspace activeModule=\{route\.id\}/);
  assert.doesNotMatch(shell, /<WellbeingCenterWorkspace|<FamilyEngagementWorkspace|<CampusSafetyWorkspace/);
});

test("connected actions use governed command endpoints and refresh server truth", () => {
  for (const method of ["transitionFamilyRequest", "confirmAppointment", "transitionSafetyIncident", "transitionSafeguardingCase"]) {
    assert.match(webClient, new RegExp(`${method}\\(`));
    assert.match(workspace, new RegExp(`client\\.${method}\\(`));
  }
  assert.match(workspace, /await onRefresh\(\)/);
  assert.match(workspace, /studentCareEvidenceHash/);
  assert.match(runtime, /studentCareEvidenceHash/);
  assert.match(workspace, /current_sequence/);
});

test("delivery truth and compact memory mark student care as source-connected", () => {
  assert.match(delivery, /Family, safety & wellbeing[\s\S]*readApi: "Implemented"[\s\S]*connectedUi: "Partial"/);
  assert.match(delivery, /Seven role-scoped student-care reads/);
  assert.match(memory, /"latest_verified_checkpoint": 67/);
  assert.match(memory, /"id": "family_safety_wellbeing"[\s\S]*"read_api": "source_complete_vertical"[\s\S]*"connected_ui": "source_connected_partial"/);
});
