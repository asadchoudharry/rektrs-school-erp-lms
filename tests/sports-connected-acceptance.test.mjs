import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("production Sports page is mounted and all nine registers are wired", async () => {
  const [page, routes, manifest] = await Promise.all([
    read("apps/platform/resources/js/pages/sports.tsx"),
    read("apps/platform/routes/web.php"),
    read("apps/platform/resources/js/app.tsx"),
  ]);
  assert.match(routes, /\/school\/sports[\s\S]*?Inertia::render\('sports'\)/);
  assert.match(manifest, /import\.meta\.glob/);
  assert.match(manifest, /Unknown Inertia page/);
  for (const register of ["sports", "teams", "team-memberships", "team-coaches", "sporting-events", "competitions", "practice-schedules", "achievements", "venues"]) {
    assert.ok(page.includes(register), register);
  }
  assert.match(page, /\/api\/v1\/sports\//);
  assert.match(page, /Idempotency-Key/);
  assert.match(page, /version/);
  assert.match(page, /Confirm deletion/);
  assert.match(page, /role="alert"/);
  assert.match(page, /role="status"/);
  assert.match(page, /aria-label="Sports registers"/);
  assert.match(page, /aria-current=/);
  assert.match(page, /max-w-7xl/);
});

test("Sports UI exposes permission-gated mutations and minimum-disclosure selectors", async () => {
  const [page, controller, profile] = await Promise.all([
    read("apps/platform/resources/js/pages/sports.tsx"),
    read("apps/platform/app/Http/Controllers/Api/V1/Sports/SportsRegisterController.php"),
    read("apps/platform/app/Domain/Identity/Actions/ProvisionOperationsRoleProfiles.php"),
  ]);
  assert.match(page, /allowed\(session,"create"\)/);
  assert.match(page, /allowed\(session,"update"\)/);
  assert.match(page, /allowed\(session,"delete"\)/);
  assert.match(page, /selection\/students/);
  assert.match(page, /selection\/employees/);
  assert.match(controller, /Gate::authorize\('sports\.registers\.create'\)/);
  assert.match(controller, /designation_code as role/);
  assert.match(profile, /sports_register_manager/);
  assert.match(profile, /sports\.registers\.delete/);
  const selector = controller.slice(controller.indexOf("public function selection"), controller.indexOf("public function index"));
  assert.doesNotMatch(selector, /email|phone|date_of_birth|household_id|salary|national_id/);
});
