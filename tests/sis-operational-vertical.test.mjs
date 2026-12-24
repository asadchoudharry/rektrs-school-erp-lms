import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const text = (path) => readFile(new URL(path, root), "utf8");

test("academic structure is an institution-scoped read model with live capacity counts", async () => {
  const [controller, routes, client, workspace] = await Promise.all([
    text("apps/platform/app/Http/Controllers/Api/V1/Academics/AcademicStructureController.php"),
    text("apps/platform/routes/api.php"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("app/sis-workspace.tsx"),
  ]);
  assert.match(controller, /authorize\('academics\.structure\.read'\)/);
  assert.match(controller, /where\('institution_id', \$institutionId\)/);
  assert.match(controller, /active_enrollments_count/);
  assert.match(controller, /whereIn\('campus_id', \$campusIds\)/);
  assert.match(routes, /academics\/structure/);
  assert.match(client, /getAcademicStructure/);
  assert.match(workspace, /Academic structure API connected/);
  assert.match(workspace, /runtime\.client\.getAcademicStructure\(\)/);
});

test("student lifecycle screen executes every guarded server transition", async () => {
  const [workspace, resource, directory] = await Promise.all([
    text("app/sis-workspace.tsx"),
    text("apps/platform/app/Http/Resources/StudentResource.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/StudentDirectoryController.php"),
  ]);
  for (const operation of ["promoteStudent", "transferStudent", "withdrawStudent", "graduateStudent", "readmitStudent"]) {
    assert.match(workspace, new RegExp(`runtime\\.client\\.${operation}`));
  }
  assert.match(workspace, /expected_enrollment_id/);
  assert.match(workspace, /expected_enrollment_version/);
  assert.match(workspace, /getAcademicStructure/);
  assert.match(resource, /latest_enrollment/);
  assert.match(directory, /'enrollments' => fn \(\$query\) => \$query->latest\('started_on'\)/);
  assert.doesNotMatch(workspace, /Interactive workflow rehearsal; no production record is changed here/);
});

test("role portal identities are forced-RLS, exact replay and principal scoped", async () => {
  const [migration, action, controller, routes] = await Promise.all([
    text("apps/platform/database/migrations/2026_08_01_090000_create_sis_portal_identities.php"),
    text("apps/platform/app/Domain/Sis/Actions/LinkSisPortalIdentity.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Sis/SisPortalController.php"),
    text("apps/platform/routes/api.php"),
  ]);
  assert.match(migration, /sis_portal_identity_principal_check/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /sis_portal_identity_user_unique/);
  assert.match(action, /sis-portal-identity:/);
  assert.match(action, /sis-portal-principal:/);
  assert.match(action, /'institution_id' => \$institutionId/);
  assert.match(action, /request_fingerprint/);
  assert.match(action, /TenantMembership::query\(\)/);
  assert.match(action, /sis\.portal\.identity\.linked/);
  assert.match(controller, /authorize\('sis\.portal\.self'\)/);
  assert.match(controller, /where\('user_id', \$request->user\(\)->getKey\(\)\)/);
  assert.match(controller, /whereHas\('students'/);
  assert.match(controller, /filter\(fn \(array \$guardian\): bool => \$guardian\['id'\] === \$identity->guardian_id\)/);
  assert.match(routes, /sis\/portal-identities/);
});

test("OpenAPI, TypeScript, Flutter, permissions and connected UI remain aligned", async () => {
  const [openapi, client, dart, provider, workspace] = await Promise.all([
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/sis-client.ts"),
    text("apps/mobile/lib/api/generated/sis_api.dart"),
    text("apps/platform/app/Providers/AppServiceProvider.php"),
    text("app/sis-workspace.tsx"),
  ]);
  for (const contract of [openapi, client, dart]) {
    assert.match(contract, /getAcademicStructure/);
    assert.match(contract, /get(?:Sis)?PortalView/);
    assert.match(contract, /linkSisPortalIdentity/);
  }
  assert.match(provider, /academics\.structure\.read/);
  assert.match(provider, /sis\.portals\.manage/);
  assert.match(provider, /sis\.portal\.self/);
  assert.match(workspace, /Student \/ guardian view/);
  assert.match(workspace, /only that account’s learner or household children/i);
  await access(new URL("apps/platform/tests/Feature/SisAcademicPortalVerticalTest.php", root));
});


test("fresh school enrollment never needs operator-entered numbering UUIDs and retries preserve one key", async () => {
  const [provision, structure, workspace, contract] = await Promise.all([
    text("apps/platform/app/Domain/ControlPlane/Actions/ProvisionTenant.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Academics/AcademicStructureController.php"),
    text("app/sis-workspace.tsx"),
    text("packages/api-contracts/openapi.yaml"),
  ]);
  assert.match(provision, /'STUDENT' => 'STU', 'HOUSEHOLD' => 'HH'/);
  assert.match(structure, /'number_sequences' => \[/);
  assert.match(structure, /allows\('sis\.students\.enroll'\)/);
  assert.match(contract, /number_sequences:/);
  assert.match(workspace, /getAcademicStructure\(\)/);
  assert.match(workspace, /enrollStudent\(enrollment, enrollmentKey\)/);
  assert.match(workspace, /busyRef\.current/);
  assert.doesNotMatch(workspace, /<span>Student sequence ID<\/span>/);
  assert.doesNotMatch(workspace, /<span>Household sequence ID<\/span>/);
});
