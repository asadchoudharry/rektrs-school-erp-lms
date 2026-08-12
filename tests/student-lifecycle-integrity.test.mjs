import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("all five lifecycle transitions share exact replay and student serialization", async () => {
  const [action, promotion, controller] = await Promise.all([
    text("apps/platform/app/Domain/Sis/Actions/TransitionStudentLifecycle.php"),
    text("apps/platform/app/Domain/Sis/Actions/PromoteStudent.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/StudentLifecycleController.php"),
  ]);

  for (const transition of ["promotion", "transfer", "withdrawal", "graduation", "readmission"]) {
    assert.match(action, new RegExp(`'${transition}'\\s*=>`));
  }
  assert.match(promotion, /transition:\s*'promotion'/);
  assert.match(action, /sis-student-lifecycle-request:/);
  assert.match(action, /sis-student-lifecycle:/);
  assert.match(action, /request_fingerprint/);
  assert.match(action, /does not match the original command or scope/);
  assert.match(action, /legacy lifecycle key has no verifiable command fingerprint/);
  assert.match(action, /strlen\(\$idempotencyKey\) > 180/);
  assert.match(controller, /strlen\(\$idempotencyKey\) <= 180/);
});

test("lifecycle receipts are tenant forced-RLS records with immutable evidence links", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_08_01_060000_harden_student_lifecycle_transitions.php",
  );

  assert.match(migration, /sis_student_lifecycle_operation_receipts/);
  assert.match(migration, /request_key_hash/);
  assert.match(migration, /request_fingerprint/);
  assert.match(migration, /from_enrollment_id/);
  assert.match(migration, /to_enrollment_id/);
  assert.match(migration, /lifecycle_event_id/);
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("stale versions, unsafe targets, terminal graduation reversal and caller replay fields fail closed", async () => {
  const action = await text(
    "apps/platform/app/Domain/Sis/Actions/TransitionStudentLifecycle.php",
  );

  assert.match(action, /expected_enrollment_id/);
  assert.match(action, /expected_enrollment_version/);
  assert.match(action, /precondition is stale/);
  assert.match(action, /'readmission'[\s\S]*'allowed_student_statuses'\s*=>\s*\['withdrawn'\]/);
  assert.match(action, /Promotion requires a different academic session/);
  assert.match(action, /Transfer requires a different campus, session or section/);
  assert.match(action, /academic_programs\.institution_id/);
  assert.match(action, /controlled by the server/);
});

test("HTTP, OpenAPI, TypeScript and Flutter expose matching version preconditions", async () => {
  const [openapi, typescript, dart, resource] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("apps/mobile/lib/api/generated/sis_api.dart"),
    text("apps/platform/app/Http/Resources/StudentResource.php"),
  ]);

  for (const contract of [openapi, typescript]) {
    assert.match(contract, /expected_enrollment_id/);
    assert.match(contract, /expected_enrollment_version/);
  }
  assert.match(openapi, /active_enrollment:[\s\S]*- version[\s\S]*- campus_id/);
  assert.match(typescript, /active_enrollment:[\s\S]*version: number;[\s\S]*campus_id: UUID/);
  assert.match(dart, /class PromoteStudentInput/);
  assert.match(dart, /class TransferStudentInput/);
  assert.match(dart, /class CloseStudentLifecycleInput/);
  assert.match(resource, /'version'\s*=>\s*\$activeEnrollment->version/);
  assert.match(resource, /'campus_id'\s*=>\s*\$activeEnrollment->campus_id/);
});

test("database feature acceptance covers replay drift, stale commands, terminal state and foreign references", async () => {
  const feature = "apps/platform/tests/Feature/StudentLifecycleIntegrityTest.php";
  await access(new URL(feature, root));
  const source = await text(feature);

  assert.match(source, /one exact command and one durable receipt/);
  assert.match(source, /stale enrollment preconditions and keeps graduation terminal/);
  assert.match(source, /foreign targets, unsafe keys and unverifiable legacy commands/);
  assert.match(source, /sis_student_lifecycle_operation_receipts/);
});
