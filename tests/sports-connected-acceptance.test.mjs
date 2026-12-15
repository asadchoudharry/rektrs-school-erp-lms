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

test("runtime tenant manifest includes Sports-owned tables and Schema::table additions", async () => {
  const manifest = await read("scripts/expected-tenant-tables.mjs");
  for (const table of ["sports", "teams", "team_memberships", "team_coach_assignments", "sporting_events", "practice_schedules", "sport_achievements", "sport_venues"]) {
    assert.ok(manifest.includes('"' + table + '"'), table);
  }
  assert.match(manifest, /Schema::table/);
  assert.match(manifest, /tenantTables/);
});

test("browser acceptance covers roles, conflict handling and mobile viewport", async () => {
  const browser = await read("scripts/acceptance/sports-browser.mjs");
  for (const marker of ["ADMIN", "MANAGER", "COACH", "M2 Synthetic Sport", "active dependencies", "390", "Sports Management"]) {
    assert.ok(browser.includes(marker), marker);
  }
  assert.ok(browser.includes("chromium.launch"));
  assert.ok(browser.includes("preskool-preview/sports.html"));
  assert.ok(!["storageState(", "tracing.start", "recordVideo"].some(marker => browser.includes(marker)));
});
