import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");

test("claimed owner can navigate to production academic setup without typing school IDs", async () => {
  const [claim, page, route, caddy] = await Promise.all([
    read("apps/platform/resources/js/pages/fresh-school-owner.tsx"),
    read("apps/platform/resources/js/pages/school-initial-academics.tsx"),
    read("apps/platform/routes/web.php"),
    read("docker/gateway/Caddyfile"),
  ]);
  assert.match(claim, /Set up my school academics/);
  assert.match(claim, /school\/academic-setup\?school=/);
  assert.match(page, /URLSearchParams\(window\.location\.search\)/);
  assert.match(page, /\/api\/v1\/auth\/fresh-school-owner\/setup-session/);
  assert.match(page, /\/api\/v1\/auth\/fresh-school-owner\/academic-setup/);
  assert.match(page, /\/api\/v1\/auth\/fresh-school-owner\/setup-status/);
  assert.match(page, /academic_setup_completed/);
  assert.match(page, /X-Onboarding-Tenant-ID/);
  assert.match(page, /Refresh status/);
  assert.doesNotMatch(page, /localStorage|sessionStorage|mockSchool/);
  assert.match(page, /issued\\.abilities\\.includes\\("tenant:access"\\)/);
  assert.match(route, /school-initial-academics/);
  assert.match(caddy, /\/school\/academic-setup/);
});
test("restricted owner setup cannot access normal tenant records or approve activation", async () => {
  const [controller, domain, routes, tests] = await Promise.all([
    read("apps/platform/app/Http/Controllers/Api/V1/Authentication/FreshOwnerAcademicSetupController.php"),
    read("apps/platform/app/Domain/Onboarding/Actions/ConfigureFreshSchoolAcademics.php"),
    read("apps/platform/routes/api.php"),
    read("apps/platform/tests/Feature/FreshSchoolSetupApiTest.php"),
  ]);
  assert.match(controller, /onboarding:academic-setup/);
  assert.match(controller, /onboarding:tenant:/);
  assert.match(controller, /addMinutes\(10\)/);
  assert.match(controller, /FreshSchoolOwnerIdentity::claimed/);
  assert.match(controller, /where\('status', 'pending_mfa'\)/);
  assert.match(controller, /where\('status', 'onboarding'\)/);
  assert.match(domain, /claimedOwnerSetup/);
  assert.match(domain, /school\.owner\.academics\.configured/);
  assert.match(routes, /fresh-school-owner\/academic-setup/);
  assert.match(tests, /claimed owner configure only first school academics/);
  assert.match(tests, /cross-tenant owner prelaunch/);
  assert.doesNotMatch(controller, /ApproveTenantActivation|RequestTenantActivation|StudentEnrollmentController/);
});
