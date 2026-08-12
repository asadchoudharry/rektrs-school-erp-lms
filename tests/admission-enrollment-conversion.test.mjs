import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("admission conversion has one tenant-isolated durable receipt and complete references", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_08_01_040000_harden_admission_enrollment_conversion.php",
  );

  for (const column of [
    "admission_application_id",
    "household_id",
    "guardian_id",
    "student_id",
    "enrollment_id",
    "family_account_id",
    "request_key_hash",
    "request_fingerprint",
    "student_number_allocation_id",
  ]) {
    assert.match(migration, new RegExp(column));
  }
  assert.match(migration, /admission_conversion_application_unique/);
  assert.match(migration, /admission_conversion_request_key_unique/);
  assert.match(migration, /students_admission_identity_unique/);
  assert.match(migration, /admission_identity_hash IS NOT NULL/);
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(
    migration,
    /USING \(tenant_id::text = nullif\(current_setting\('app\.tenant_id', true\), ''\)\)/,
  );
});

test("accepted admission conversion is advisory-serialized, exact-replay-only and atomic", async () => {
  const action = await text(
    "apps/platform/app/Domain/Admissions/Actions/ConvertAcceptedAdmission.php",
  );

  assert.match(action, /admission-conversion:/);
  assert.match(action, /guardian-household:/);
  assert.match(action, /student-identity:/);
  assert.match(action, /'student_identity_hash' => \$studentIdentityHash/);
  assert.match(action, /DB::transaction/);
  assert.match(action, /status !== 'accepted'/);
  assert.match(action, /only the exact original replay is allowed/i);
  assert.match(action, /legacy or partial admission conversion cannot be safely replayed/i);
  assert.match(action, /AdmissionEnrollmentConversion::query\(\)->create/);
  assert.match(action, /'status' => 'enrolled'/);
  assert.match(action, /StudentLifecycleEvent::query\(\)->create/);
  assert.match(action, /AdmissionApplicationEvent::query\(\)->create/);
  assert.match(action, /admission\.application\.converted_to_enrollment/);
});

test("conversion numbers and identity links are server owned", async () => {
  const [request, action] = await Promise.all([
    text("apps/platform/app/Http/Requests/ConvertAcceptedAdmissionRequest.php"),
    text("apps/platform/app/Domain/Admissions/Actions/ConvertAcceptedAdmission.php"),
  ]);

  for (const field of ["student_number", "household_number", "account_number", "date_of_birth", "currency", "household_id", "student_id", "family_account_id"]) {
    assert.match(request, new RegExp(`'${field}' => \\[\'prohibited\'\\]`));
  }
  assert.match(action, /sequenceCode: 'STUDENT'/);
  assert.match(action, /sequenceCode: 'HOUSEHOLD'/);
  assert.match(action, /sequenceCode: 'FAMILY_ACCOUNT'/);
  assert.match(action, /scopeType: 'tenant'/);
  assert.match(action, /Unknown or server-owned conversion input is not allowed/);
  assert.match(action, /DB::table\('tenants'\)[\s\S]*->value\('currency'\)/);
  assert.doesNotMatch(action, /\$input\['currency'\]/);
});

test("generic admission transition cannot bypass record creation", async () => {
  const [transition, request, openapi] = await Promise.all([
    text("apps/platform/app/Domain/Admissions/Actions/TransitionAdmissionApplication.php"),
    text("apps/platform/app/Http/Requests/TransitionAdmissionApplicationRequest.php"),
    text("packages/api-contracts/openapi.yaml"),
  ]);

  assert.match(transition, /'accepted' => \[\]/);
  assert.doesNotMatch(request, /'enrolled'/);
  const transitionSchema = openapi
    .split("    TransitionAdmissionApplicationRequest:\n")[1]
    .split("    AdmissionApplicationDocument:\n")[0];
  assert.doesNotMatch(transitionSchema, /- enrolled/);
});

test("application DOB is persisted before conversion and never re-trusted from conversion input", async () => {
  const [migration, submission, model, conversionRequest] = await Promise.all([
    text("apps/platform/database/migrations/2026_08_01_040000_harden_admission_enrollment_conversion.php"),
    text("apps/platform/app/Domain/Admissions/Actions/SubmitAdmissionApplication.php"),
    text("apps/platform/app/Domain/Admissions/Models/AdmissionApplication.php"),
    text("apps/platform/app/Http/Requests/ConvertAcceptedAdmissionRequest.php"),
  ]);

  assert.match(migration, /date\('date_of_birth'\)->nullable/);
  assert.match(submission, /'date_of_birth' => \$input\['date_of_birth'\]/);
  assert.match(model, /'date_of_birth' => 'immutable_date'/);
  assert.match(conversionRequest, /'date_of_birth' => \['prohibited'\]/);
});

test("OpenAPI, TypeScript and Flutter expose the same replay-safe conversion operation", async () => {
  const [openapi, typescript, dart] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/admissions-finance-client.ts"),
    text("apps/mobile/lib/api/generated/admissions_finance_api.dart"),
  ]);

  assert.match(openapi, /operationId: convertAcceptedAdmission/);
  assert.match(openapi, /ConvertAcceptedAdmissionRequest/);
  assert.match(openapi, /AdmissionEnrollmentConversionDocument/);
  assert.match(typescript, /export type ConvertAcceptedAdmissionRequest/);
  assert.match(typescript, /convertAcceptedAdmission\(/);
  assert.match(typescript, /enrollment-conversions/);
  assert.match(dart, /class ConvertAcceptedAdmissionInput/);
  assert.match(dart, /Future<JsonMap> convertAcceptedAdmission/);
  assert.match(dart, /enrollment-conversions/);
});

test("delivery evidence keeps conversion source-complete and runtime pending", async () => {
  const [workspace, acceptance, status] = await Promise.all([
    text("app/admissions-finance-workspace.tsx"),
    text("docs/PHASE_5_ACCEPTANCE.md"),
    text("docs/STATUS.md"),
  ]);

  assert.match(workspace, /Create enrollment/);
  assert.match(workspace, /atomically creates or reuses the household/i);
  assert.match(acceptance, /atomic accepted-application conversion/i);
  assert.match(acceptance, /pending Docker\/PostgreSQL execution/i);
  assert.match(status, /production release state: \*\*NO-GO\*\*/i);
});
