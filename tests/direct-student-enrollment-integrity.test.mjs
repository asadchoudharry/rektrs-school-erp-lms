import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("direct SIS enrollment has one forced-RLS durable receipt and shared learner identity", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_08_01_050000_harden_direct_student_enrollment.php",
  );

  for (const column of [
    "institution_id",
    "campus_id",
    "academic_session_id",
    "household_id",
    "guardian_id",
    "student_id",
    "enrollment_id",
    "student_number_allocation_id",
    "request_key_hash",
    "request_fingerprint",
  ]) {
    assert.match(migration, new RegExp(column));
  }
  assert.match(migration, /sis_enrollment_request_key_unique/);
  assert.match(migration, /students_identity_unique/);
  assert.match(migration, /student_identity_hash IS NOT NULL/);
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(
    migration,
    /USING \(tenant_id::text = nullif\(current_setting\('app\.tenant_id', true\), ''\)\)/,
  );
});

test("direct enrollment serializes absent keys and permits only exact replay", async () => {
  const action = await text("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php");

  assert.match(action, /sis-student-enrollment:/);
  assert.match(action, /pg_advisory_xact_lock/);
  assert.match(action, /StudentEnrollmentReceipt::query\(\)/);
  assert.match(action, /request_fingerprint/);
  assert.match(action, /does not match the original payload or scope/i);
  assert.match(action, /legacy enrollment key has no verifiable request fingerprint/i);
  assert.match(action, /DB::transaction/);
  assert.match(action, /attempts: 5/);
});

test("student and household numbers are server owned and transaction allocated", async () => {
  const [request, action, controller] = await Promise.all([
    text("apps/platform/app/Http/Requests/EnrollStudentRequest.php"),
    text("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/StudentEnrollmentController.php"),
  ]);

  for (const field of ["student_number", "household_number", "student_id", "household_id", "guardian_id", "enrollment_id"]) {
    assert.match(request, new RegExp(`'${field}' => \\[\'prohibited\'\\]`));
  }
  assert.match(action, /sequenceCode: 'STUDENT'/);
  assert.match(action, /sequenceCode: 'HOUSEHOLD'/);
  assert.match(action, /scopeType: 'tenant'/);
  assert.match(action, /Unknown or server-owned student enrollment input is not allowed/);
  assert.match(controller, /strlen\(\$idempotencyKey\) <= 180/);
});

test("duplicate learner, guardian household, roll and scoped academic references fail closed", async () => {
  const action = await text("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php");

  assert.match(action, /guardian-household:/);
  assert.match(action, /student-identity:/);
  assert.match(action, /enrollment-roll:/);
  assert.match(action, /matching student already exists and requires duplicate reconciliation/i);
  assert.match(action, /roll number already belongs to an active enrollment/i);
  assert.match(action, /academic_programs\.institution_id/);
  assert.match(action, /admission date must fall inside the active campus session/i);
});

test("admission conversion and direct SIS enrollment share one learner identity lock", async () => {
  const [direct, conversion] = await Promise.all([
    text("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php"),
    text("apps/platform/app/Domain/Admissions/Actions/ConvertAcceptedAdmission.php"),
  ]);

  assert.match(direct, /student-identity:/);
  assert.match(conversion, /student-identity:/);
  assert.match(direct, /'student_identity_hash' => \$studentIdentityHash/);
  assert.match(conversion, /'student_identity_hash' => \$studentIdentityHash/);
});

test("OpenAPI, TypeScript and Flutter expose the same server-numbered request", async () => {
  const [openapi, typescript, dart] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("apps/mobile/lib/api/generated/sis_api.dart"),
  ]);
  const schema = openapi
    .split("    EnrollStudentRequest:\n")[1]
    .split("    PromoteStudentRequest:\n")[0];

  for (const field of ["student_number_sequence_id", "household_number_sequence_id", "period_key"]) {
    assert.match(schema, new RegExp(field));
    assert.match(typescript, new RegExp(field));
  }
  assert.doesNotMatch(schema, /^\s{8}student_number:/m);
  assert.doesNotMatch(schema, /^\s{8}household_number:/m);
  assert.match(typescript, /date_of_birth: ISODate/);
  assert.match(typescript, /guardian_email: string; guardian_phone\?: string \| null/);
  assert.match(typescript, /guardian_email\?: string \| null; guardian_phone: string/);
  assert.match(dart, /class EnrollStudentInput/);
  assert.match(dart, /student_number_sequence_id/);
  assert.match(dart, /household_number_sequence_id/);
  assert.match(dart, /A guardian email or phone is required/);
  assert.match(dart, /between 16 and 180 characters/);
});

test("delivery evidence keeps direct enrollment source-hardened and runtime pending", async () => {
  const [workspace, acceptance, status] = await Promise.all([
    text("app/sis-workspace.tsx"),
    text("docs/PHASE_3_ACCEPTANCE.md"),
    text("docs/STATUS.md"),
  ]);

  assert.match(workspace, /Exact replay · server numbers/i);
  assert.match(acceptance, /durable exact-replay receipt/i);
  assert.match(acceptance, /Pending PostgreSQL\/Pest\/RLS/i);
  assert.match(status, /production release state: \*\*NO-GO\*\*/i);
});
