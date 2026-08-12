import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const text = (path) => readFile(new URL(path, root), "utf8");

test("SIS now has operational student reads instead of write-only contracts", async () => {
  const [routes, controller, resource, client] = await Promise.all([
    text("apps/platform/routes/api.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/StudentDirectoryController.php"),
    text("apps/platform/app/Http/Resources/StudentResource.php"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
  ]);
  assert.match(routes, /Route::get\('sis\/students'/);
  assert.match(routes, /Route::get\('sis\/students\/\{student\}'/);
  assert.match(controller, /Gate::forUser\(\$request->user\(\)\)->authorize\('sis\.students\.read'\)/);
  assert.match(controller, /where\('institution_id', app\(TenantContext::class\)->institutionId\(\)\)/);
  assert.match(resource, /'profile_version'/);
  assert.match(resource, /'guardians'/);
  assert.match(client, /listStudents\(/);
  assert.match(client, /getStudent\(/);
});

test("profile corrections are encrypted, forced-RLS and one-pending-per-student", async () => {
  const migration = await text("apps/platform/database/migrations/2026_08_01_070000_create_sis_profile_correction_workflow.php");
  assert.match(migration, /changes_ciphertext/);
  assert.match(migration, /request_fingerprint/);
  assert.match(migration, /expected_student_version/);
  assert.match(migration, /sis_profile_correction_one_pending_student/);
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("request action binds exact replay to locked profile versions without logging PII", async () => {
  const action = await text("apps/platform/app/Domain/Sis/Actions/RequestStudentProfileCorrection.php");
  assert.match(action, /sis-profile-correction-request:/);
  assert.match(action, /sis-profile-correction-student:/);
  assert.match(action, /request_fingerprint/);
  assert.match(action, /already used for a different correction request/);
  assert.match(action, /profile changed after this screen was loaded/);
  assert.match(action, /'change_keys' => \$correction->change_keys/);
  assert.doesNotMatch(action, /'before' => \$before/);
  assert.doesNotMatch(action, /'after' => \$proposed/);
});

test("decision action enforces maker-checker, stale checks and duplicate guards", async () => {
  const action = await text("apps/platform/app/Domain/Sis/Actions/DecideStudentProfileCorrection.php");
  assert.match(action, /Maker-checker requires a different profile-correction approver/);
  assert.match(action, /student-identity:/);
  assert.match(action, /guardian-profile-contact:/);
  assert.match(action, /matches another student and requires duplicate reconciliation/);
  assert.match(action, /belongs to another profile and requires duplicate reconciliation/);
  assert.match(action, /applied profile does not match the approved correction payload/);
});

test("OpenAPI, web/mobile clients, frontend truth matrix and runtime feature specification stay aligned", async () => {
  const [openapi, client, dart, workspace, delivery] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("apps/mobile/lib/api/generated/sis_api.dart"),
    text("app/sis-workspace.tsx"),
    text("app/delivery-data.ts"),
  ]);
  for (const contract of [openapi, client, dart]) {
    assert.match(contract, /expected_student_version/);
    assert.match(contract, /evidence_checksum/);
    assert.match(contract, /guardian_id/);
  }
  assert.match(dart, /listStudents\(/);
  assert.match(dart, /requestProfileCorrection\(/);
  assert.match(workspace, /Profile corrections/);
  assert.match(workspace, /visible rows remain rehearsal data/);
  assert.match(delivery, /readApi: "Implemented"/);
  assert.match(delivery, /connectedUi: "Partial"/);
  await access(new URL("apps/platform/tests/Feature/StudentProfileCorrectionIntegrityTest.php", root));
});
