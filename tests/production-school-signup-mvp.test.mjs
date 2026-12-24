import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const text = (path) => readFile(new URL("../" + path, import.meta.url), "utf8");

test("production Laravel home is for schools, not a control-plane placeholder", async () => {
  const [home, routes] = await Promise.all([
    text("apps/platform/resources/js/pages/platform-status.tsx"),
    text("apps/platform/routes/web.php"),
  ]);
  assert.match(home, /REKTRS/);
  assert.match(home, /Start school registration/);
  assert.match(home, /Illustrative overview/);
  assert.match(home, /review, account verification and school activation/);
  assert.match(home, /href="\/start-school"/);
  assert.doesNotMatch(home, /Control-plane foundation/);
  assert.match(routes, /\/start-school/);
  assert.match(routes, /Inertia::render\('school-application'\)/);
  const gateway = await text("docker/gateway/Caddyfile");
  assert.match(gateway, /@laravel path \/api\/\*/);
  assert.match(gateway, /\/ \/start-school/);
  assert.match(gateway, /handle @laravel/);
});

test("production application sends real protected request and tracks server status", async () => {
  const [page, routes, controller, migration] = await Promise.all([
    text("apps/platform/resources/js/pages/school-application.tsx"),
    text("apps/platform/routes/api.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/PublicSite/SchoolSignupController.php"),
    text("apps/platform/database/migrations/2026_10_13_090000_create_school_signup_requests.php"),
  ]);
  assert.match(page, /fetch\("\/api\/v1\/public\/school-applications"/);
  assert.match(page, /Idempotency-Key/);
  assert.match(page, /X-Application-Key/);
  assert.match(page, /tracking_key/);
  assert.match(page, /private key is shown only once/i);
  assert.doesNotMatch(page, /localStorage|sessionStorage|mockApplication/);
  assert.match(routes, /throttle:school-signup/);
  assert.match(controller, /Crypt::encryptString/);
  assert.match(controller, /pg_advisory_xact_lock/);
  assert.match(controller, /Gate::forUser\(\$request->user\(\)\)->authorize\('platform.onboarding.manage'\)/);
  assert.match(migration, /school_signup_requests/);
  assert.match(migration, /tracking_token_hash/);
  assert.doesNotMatch(controller, /ProvisionTenant::class/);
});
