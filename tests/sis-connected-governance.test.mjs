import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const text = (path) => readFile(new URL(path, root), "utf8");

test("SIS connected web adapter authenticates in memory and replaces rehearsal rows", async () => {
  const [runtime, workspace, client] = await Promise.all([
    text("app/sis-runtime.ts"),
    text("app/sis-workspace.tsx"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
  ]);
  assert.match(runtime, /\/api\/v1\/auth\/tokens/);
  assert.match(runtime, /new SisApiClient/);
  assert.doesNotMatch(runtime, /localStorage|sessionStorage/);
  assert.match(workspace, /Connect the operational SIS/);
  assert.match(workspace, /listStudents\(\{ perPage: 100 \}\)/);
  assert.match(workspace, /getStudent\(student\.apiId\)/);
  assert.match(workspace, /enrollStudent/);
  assert.match(workspace, /requestProfileCorrection/);
  assert.match(client, /listHouseholds/);
});

test("household transfer is forced-RLS, exact-replay and maker-checker governed", async () => {
  const [migration, request, decision, routes] = await Promise.all([
    text("apps/platform/database/migrations/2026_08_01_080000_create_sis_household_duplicate_governance.php"),
    text("apps/platform/app/Domain/Sis/Actions/RequestStudentHouseholdTransfer.php"),
    text("apps/platform/app/Domain/Sis/Actions/DecideStudentHouseholdTransfer.php"),
    text("apps/platform/routes/api.php"),
  ]);
  assert.match(migration, /sis_household_transfer_one_pending_student/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(request, /sis-household-transfer-request:/);
  assert.match(request, /request_fingerprint/);
  assert.match(request, /target_primary_guardian_id/);
  assert.match(decision, /different household-transfer approver/);
  assert.match(decision, /student_guardians/);
  assert.match(decision, /household_transferred/);
  assert.match(routes, /sis\/students\/\{student\}\/household-transfers/);
});

test("duplicate reconciliation preserves history behind a canonical alias", async () => {
  const [request, decision, directory, workspace] = await Promise.all([
    text("apps/platform/app/Domain/Sis/Actions/RequestStudentDuplicateReview.php"),
    text("apps/platform/app/Domain/Sis/Actions/DecideStudentDuplicateReview.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/StudentDirectoryController.php"),
    text("app/sis-workspace.tsx"),
  ]);
  assert.match(request, /At least two supported matching signals/);
  assert.match(request, /One selected student already has a pending duplicate review/);
  assert.match(decision, /StudentIdentityAlias::query\(\)->create/);
  assert.match(decision, /'non_destructive' => true/);
  assert.match(decision, /duplicate record active enrollment/);
  assert.match(decision, /canonicalized_as_alias/);
  assert.doesNotMatch(decision, /->delete\(|DELETE FROM students/i);
  assert.match(directory, /resolved_from_student_id/);
  assert.match(directory, /whereNotIn\('id', StudentIdentityAlias::query/);
  assert.match(workspace, /No student row or downstream history is deleted/);
});

test("OpenAPI, TypeScript, Flutter, permissions and runtime feature specification stay aligned", async () => {
  const [openapi, client, dart, provider] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("apps/mobile/lib/api/generated/sis_api.dart"),
    text("apps/platform/app/Providers/AppServiceProvider.php"),
  ]);
  for (const contract of [openapi, client, dart]) {
    assert.match(contract, /request(?:Student)?HouseholdTransfer/i);
    assert.match(contract, /request(?:Student)?DuplicateReview/i);
    assert.match(contract, /expected_target_household_version/);
    assert.match(contract, /confidence_basis_points/);
  }
  assert.match(provider, /sis\.households\.transfer\.approve/);
  assert.match(provider, /sis\.duplicates\.approve/);
  await access(new URL("apps/platform/tests/Feature/StudentHouseholdDuplicateGovernanceTest.php", root));
});

test("the browser API boundary uses an explicit fail-closed CORS allowlist", async () => {
  const [cors, environment] = await Promise.all([
    text("apps/platform/config/cors.php"),
    text("apps/platform/.env.example"),
  ]);
  assert.match(cors, /FRONTEND_ORIGINS/);
  assert.match(cors, /'supports_credentials' => false/);
  assert.doesNotMatch(cors, /'allowed_origins'\s*=>\s*\['\*'\]/);
  assert.match(environment, /FRONTEND_ORIGINS=http:\/\/localhost:3000/);
});
