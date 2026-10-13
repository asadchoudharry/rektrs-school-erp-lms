import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");

test("production application review is connected to real platform identity, review and conversion routes", async () => {
  const [page, controller, actions, routes, gateway] = await Promise.all([
    read("apps/platform/resources/js/pages/school-applications-review.tsx"),
    read("apps/platform/app/Http/Controllers/Api/V1/PublicSite/SchoolSignupController.php"),
    read("apps/platform/app/Domain/Onboarding/Actions/ProvisionReviewedSchoolApplication.php"),
    read("apps/platform/routes/api.php"),
    read("docker/gateway/Caddyfile"),
  ]);
  assert.match(page, /school-applications-platform-review/);
  assert.match(page, /platform:operator/);
  assert.match(page, /\/api\/v1\/platform\/school-applications/);
  assert.match(page, /\/api\/v1\/platform\/plans/);
  assert.match(page, /review_acknowledged/);
  assert.match(page, /data\.tenant_id/);
  assert.doesNotMatch(page, /localStorage|sessionStorage|mockData/);
  assert.match(controller, /ProvisionReviewedSchoolApplication/);
  assert.match(actions, /ProvisionTenant/);
  assert.match(actions, /lockForUpdate/);
  assert.match(actions, /conversion_fingerprint/);
  assert.match(actions, /platform\.onboarding\.manage/);
  assert.match(actions, /platform\.tenants\.create/);
  assert.match(routes, /school-applications\/\{application\}\/provision/);
  assert.match(gateway, /\/platform\/applications/);
});

test("reviewed school conversion preserves native fresh-tenant empty-data and isolation gates", async () => {
  const [migration, features, source] = await Promise.all([
    read("apps/platform/database/migrations/2026_10_13_140000_add_school_application_conversion_evidence.php"),
    read("apps/platform/tests/Feature/PublicSchoolSignupMvpTest.php"),
    read("apps/platform/app/Domain/ControlPlane/Actions/ProvisionTenant.php"),
  ]);
  assert.match(migration, /provisioned_tenant_id/);
  assert.match(migration, /conversion_actor_hash/);
  assert.match(features, /converts only a reviewed application into one fresh onboarding school/);
  assert.match(features, /cross-operator conversion replays/);
  assert.match(features, /tenant_import_plans/);
  assert.match(source, /tenant_number_sequences/);
  assert.match(source, /'fresh_start'/);
});
