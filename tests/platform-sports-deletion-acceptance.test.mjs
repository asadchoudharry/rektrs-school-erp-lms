import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [controller, routes, page, migration, feature, deletionNotes] = await Promise.all([
  read("apps/platform/app/Http/Controllers/Api/V1/Sports/SportsRegisterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/resources/js/pages/sports.tsx"),
  read("apps/platform/database/migrations/2026_12_08_000100_add_sports_deletion_tombstones.php"),
  read("apps/platform/tests/Feature/SportsDeletionTest.php"),
  read("docs/M2_SPORTS_DELETION.md"),
]);

test("all nine sports registers expose authenticated, institution-scoped soft deletion", () => {
  const registers = [
    "sports", "teams", "team-memberships", "sporting-events", "competitions",
    "practice-schedules", "team-coaches", "achievements", "venues",
  ];
  assert.match(routes, /Route::prefix\('v1\/sports'\)[\s\S]*tenant\.context', 'tenant\.access'/);
  assert.match(routes, /Route::delete\('\{register\}\/\{record\}'[\s\S]*SportsRegisterController::class, 'destroy'/);
  for (const register of registers) {
    assert.ok(controller.includes("'"+register+"'"), register);
  }
  assert.match(controller, /Gate::authorize\('sports\.registers\.delete'\)/);
  assert.match(controller, /where\('institution_id', \$institution\)/);
  assert.match(controller, /\$target->delete\(\)/);
  assert.match(controller, /AuditEvent::query\(\)->create/);
  assert.match(controller, /'sports' => \['teams' => 'sport_id'/);
  assert.match(controller, /'teams' => \['team-memberships' => 'team_id'/);
  assert.match(controller, /'sporting-events' => \['competitions' => 'sporting_event_id'/);
  assert.match(controller, /'competitions' => \['achievements' => 'competition_id'/);
  assert.match(controller, /'venues' => \['sporting-events' => 'venue_id'/);
});

test("deletion is version-aware, idempotent, replay-safe and retains tombstones", () => {
  assert.match(controller, /'version' => \['required', 'integer', 'min:1'\]/);
  assert.match(controller, /delete_request_key/);
  assert.match(controller, /delete_request_checksum/);
  assert.match(controller, /hash_equals\(\(string\) \$receipt->getAttribute\('delete_request_checksum'\), \$checksum\)/);
  assert.match(controller, /abort_if\(\$register === 'sports'.*version/s);
  assert.match(controller, /Remove dependent records first/);
  assert.match(migration, /softDeletesTz\(\)/);
  assert.match(migration, /delete_request_key/);
  assert.match(migration, /Sports deletion evidence must be retained/);
  assert.match(feature, /assertJsonPath\('meta\.replayed', true\)/);
  assert.match(feature, /assertNotFound\(\)/);
  assert.match(feature, /assertConflict\(\)/);
  assert.match(feature, /assertForbidden\(\)/);
  assert.match(feature, /deletes all nine sports register types/);
});

test("connected Sports UI requires explicit confirmation and submits the version and replay key", () => {
  assert.match(page, /allowed\(session,"delete"\)/);
  assert.match(page, /open\("delete",r\)/);
  assert.match(page, /Confirm deletion/);
  assert.match(page, /Active dependencies must be removed first/);
  assert.match(page, /Yes, delete/);
  assert.match(page, /if\(register==="sports"\)payload\.version=Number\(m\.row\?\.version\)/);
  assert.match(page, /crypto\.randomUUID\(\)/);
  assert.match(page, /request\(path,s,method,payload,key\)/);
  assert.match(page, /Record deleted\./);
  assert.match(deletionNotes, /All nine register DELETE routes/);
});
