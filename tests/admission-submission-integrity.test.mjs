import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("admission submission evidence is database-bound and duplicate-active identities are unique", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_08_01_030000_harden_admission_application_submission.php",
  );

  assert.match(migration, /number_allocation_id/);
  assert.match(migration, /request_key_hash/);
  assert.match(migration, /request_fingerprint/);
  assert.match(migration, /duplicate_identity_hash/);
  assert.match(migration, /admission_applications_request_evidence_complete/);
  assert.match(migration, /admission_applications_active_duplicate_identity_unique/);
  assert.match(migration, /status NOT IN \('rejected', 'withdrawn'\)/);
  assert.match(migration, /tenant_id', 'institution_id', 'application_number/);
});

test("admission application numbers and replay identity are server controlled", async () => {
  const action = await text(
    "apps/platform/app/Domain/Admissions/Actions/SubmitAdmissionApplication.php",
  );
  const controller = await text(
    "apps/platform/app/Http/Controllers/Api/V1/Admissions/AdmissionApplicationController.php",
  );

  assert.match(action, /pg_advisory_xact_lock\(hashtextextended\(\?, 0\)\)/);
  assert.match(action, /admission-submit:/);
  assert.match(action, /admission-identity:/);
  assert.match(action, /Admission replay payload does not match the original request/);
  assert.match(action, /legacy admission key cannot be safely replayed/);
  assert.match(action, /sequenceCode: 'ADMISSION_APPLICATION'/);
  assert.match(action, /'application_number' => \$numberAllocation\['rendered_number'\]/);
  assert.doesNotMatch(action, /\$input\['application_number'\]/);
  assert.match(controller, /strlen\(\$idempotencyKey\) <= 180/);
  assert.match(controller, /\$result\['replayed'\].*Response::HTTP_OK.*Response::HTTP_CREATED/s);
});

test("admission references are locked to the active institution, campus and session", async () => {
  const request = await text(
    "apps/platform/app/Http/Requests/SubmitAdmissionApplicationRequest.php",
  );
  const action = await text(
    "apps/platform/app/Domain/Admissions/Actions/SubmitAdmissionApplication.php",
  );

  assert.match(request, /sequence_code', 'ADMISSION_APPLICATION'/);
  assert.match(request, /where\('institution_id', \$institutionId\)/);
  assert.match(request, /'application_number' => \['prohibited'\]/);
  assert.match(action, /Application numbers are allocated by the server/);
  assert.match(action, /lockScopedReferences\(/);
  assert.match(action, /academic_session_id/);
  assert.match(action, /academic_programs\.institution_id/);
  assert.match(action, /does not belong to the selected institution program/);
});

test("OpenAPI, TypeScript and Flutter admission contracts reject caller numbers", async () => {
  const [openapi, typescript, dart] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/admissions-finance-client.ts"),
    text("apps/mobile/lib/api/generated/admissions_finance_api.dart"),
  ]);
  const requestSchema = openapi
    .split("    SubmitAdmissionApplicationRequest:\n")[1]
    .split("    TransitionAdmissionApplicationRequest:\n")[0];
  const typescriptRequest = typescript
    .split("export type SubmitAdmissionApplicationRequest = {")[1]
    .split("\n};", 1)[0];

  assert.match(requestSchema, /required:[\s\S]*number_sequence_id[\s\S]*period_key/);
  assert.doesNotMatch(requestSchema, /application_number/);
  assert.match(typescriptRequest, /number_sequence_id: UUID/);
  assert.match(typescriptRequest, /period_key: string/);
  assert.doesNotMatch(typescriptRequest, /application_number/);
  assert.match(dart, /class SubmitAdmissionApplicationInput/);
  assert.match(dart, /'number_sequence_id': numberSequenceId/);
  assert.doesNotMatch(dart, /'application_number'/);
});

test("delivery evidence states admission replay and numbering without promoting runtime", async () => {
  const [delivery, acceptance, status] = await Promise.all([
    text("app/delivery-data.ts"),
    text("docs/PHASE_5_ACCEPTANCE.md"),
    text("docs/STATUS.md"),
  ]);

  assert.match(delivery, /exact-replay-only admission\/invoice\/payment submission/i);
  assert.match(acceptance, /server-allocated application number/i);
  assert.match(acceptance, /pending Docker\/PostgreSQL execution/i);
  assert.match(status, /production release state: \*\*NO-GO\*\*/i);
});
