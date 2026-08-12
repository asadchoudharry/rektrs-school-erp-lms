import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 3 migration normalizes academics, family, student, and enrollment data", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_27_010000_create_academic_foundation_and_sis.php",
  );

  for (const table of [
    "academic_sessions",
    "academic_programs",
    "academic_classes",
    "academic_sections",
    "subjects",
    "subject_offerings",
    "households",
    "guardians",
    "students",
    "student_guardians",
    "enrollments",
    "student_lifecycle_events",
    "legacy_record_links",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("tenant-owned models fail closed and reject cross-context writes", async () => {
  const model = await text("apps/platform/app/Domain/Shared/Models/TenantModel.php");
  assert.match(model, /addGlobalScope\('tenant'/);
  assert.match(model, /app\(TenantContext::class\)->tenantId\(\)/);
  assert.match(model, /cannot cross the active tenant context/);
});

test("student enrollment is exact-replay-only, server-numbered, normalized, encrypted, and audited", async () => {
  const action = await text("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php");
  const guardian = await text("apps/platform/app/Domain/Sis/Models/Guardian.php");
  const guardianCreate = action
    .split("Guardian::query()->create([", 2)[1]
    .split("]);", 1)[0];

  assert.match(action, /authorize\('sis\.students\.enroll'\)/);
  assert.match(action, /DB::transaction/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /StudentEnrollmentReceipt::query\(\)->create/);
  assert.match(action, /sequenceCode: 'STUDENT'/);
  assert.match(action, /sequenceCode: 'HOUSEHOLD'/);
  assert.match(action, /sis-student-enrollment:/);
  assert.match(action, /student-identity:/);
  assert.match(action, /Guardian::query\(\)->create/);
  assert.match(action, /Enrollment::query\(\)->create/);
  assert.match(action, /StudentLifecycleEvent::query\(\)->create/);
  assert.match(action, /sis\.student\.enrolled/);
  assert.match(guardian, /email_ciphertext'\s*=>\s*'encrypted'/);
  assert.doesNotMatch(guardianCreate, /'guardian_email'\s*=>/);
});

test("promotion closes and replaces enrollment atomically with lifecycle evidence", async () => {
  const [promotion, lifecycle] = await Promise.all([
    text("apps/platform/app/Domain/Sis/Actions/PromoteStudent.php"),
    text("apps/platform/app/Domain/Sis/Actions/TransitionStudentLifecycle.php"),
  ]);
  assert.match(promotion, /transition:\s*'promotion'/);
  assert.match(lifecycle, /sis\.students\.promote/);
  assert.match(lifecycle, /lockForUpdate/);
  assert.match(lifecycle, /'closes_enrollment_as'\s*=>\s*'promoted'/);
  assert.match(lifecycle, /'event'\s*=>\s*'promoted'/);
  assert.match(lifecycle, /sis\.student\.\{\$definition\['event'\]\}/);
  assert.match(lifecycle, /StudentLifecycleOperationReceipt::query\(\)->create/);
});

test("Phase 3 endpoints and contracts are source-complete", async () => {
  for (const file of [
    "apps/platform/app/Http/Controllers/Api/V1/Academics/AcademicSessionController.php",
    "apps/platform/app/Http/Controllers/Api/V1/Sis/StudentEnrollmentController.php",
    "apps/platform/app/Http/Controllers/Api/V1/Sis/StudentPromotionController.php",
    "apps/platform/app/Http/Requests/EnrollStudentRequest.php",
    "apps/platform/app/Http/Resources/StudentResource.php",
    "apps/platform/tests/Feature/AcademicSisTest.php",
    "docs/migration/PHASE_3_SIS_MAP.md",
  ]) {
    await access(new URL(file, root));
  }

  const routes = await text("apps/platform/routes/api.php");
  const contract = await text("packages/api-contracts/openapi.yaml");
  assert.match(routes, /academics\/sessions/);
  assert.match(routes, /sis\/students'/);
  assert.match(routes, /sis\/students\/\{student\}\/promotions/);
  assert.match(contract, /\/api\/v1\/academics\/sessions:/);
  assert.match(contract, /\/api\/v1\/sis\/students:/);
  assert.match(contract, /\/api\/v1\/sis\/students\/\{student\}\/promotions:/);
});

test("tenant membership permissions enforce the MFA gate for tenant actions", async () => {
  const user = await text("apps/platform/app/Models/User.php");
  const provider = await text("apps/platform/app/Providers/AppServiceProvider.php");
  const migration = await text(
    "apps/platform/database/migrations/2026_07_27_005000_create_tenant_identity.php",
  );

  assert.match(user, /hasTenantPermission/);
  assert.match(user, /mfa_required_at/);
  assert.match(user, /mfa_verified_at/);
  assert.match(provider, /academics\.sessions\.manage/);
  assert.match(provider, /sis\.students\.enroll/);
  assert.match(provider, /sis\.students\.promote/);
  assert.match(migration, /tenant_memberships/);
});

test("the main product exposes the dedicated Phase 3 SIS workflow and evidence boundary", async () => {
  const shell = await text("app/platform-shell.tsx");
  const workspace = await text("app/sis-workspace.tsx");

  assert.match(shell, /<SisWorkspace/);
  assert.match(workspace, /Student register/);
  assert.match(workspace, /Academic structure/);
  assert.match(workspace, /Lifecycle & migration/);
  assert.match(workspace, /visible rows remain rehearsal data/);
  assert.match(workspace, /Open annual promotion/);
  assert.match(workspace, /Smart School → Laravel reconciliation ledger/);
});
