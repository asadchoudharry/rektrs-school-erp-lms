import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");

test("first school day is delivered through production Laravel/Inertia and Dokploy gateway", async () => {
  const [routes, gateway, home, page, owner] = await Promise.all([
    read("apps/platform/routes/web.php"),
    read("docker/gateway/Caddyfile"),
    read("apps/platform/resources/js/pages/platform-status.tsx"),
    read("apps/platform/resources/js/pages/school-day-one.tsx"),
    read("apps/platform/resources/js/pages/fresh-school-owner.tsx"),
  ]);
  assert.match(routes, /\/school\/get-started/);
  assert.match(routes, /Inertia::render\('school-day-one'\)/);
  assert.match(gateway, /\/school\/get-started/);
  assert.match(home, /href="\/school\/get-started"/);
  assert.match(owner, /href="\/school\/get-started"/);
  assert.match(page, /\/api\/v1\/auth\/school-contexts/);
  assert.match(page, /\/api\/v1\/auth\/tokens/);
  assert.match(page, /\/api\/v1\/academics\/structure/);
  assert.match(page, /\/api\/v1\/sis\/students/);
  assert.match(page, /X-Tenant-ID/);
  assert.match(page, /X-Institution-ID/);
  assert.match(page, /X-Campus-ID/);
  assert.match(page, /X-Academic-Session-ID/);
  assert.match(page, /Idempotency-Key/);
  assert.ok(page.includes("permission:sis.students.enroll"));
  assert.ok(page.includes("permission:*"));
  assert.ok(page.includes("disabled={!canAdd || busy}"));
  assert.match(page, /Student admission receipt/);
  assert.ok(page.includes("submissionKey.current = null"));
  assert.match(page, /periodFor\(current\)/);
  assert.match(page, /student_number_sequence_id/);
  assert.match(page, /household_number_sequence_id/);
  assert.doesNotMatch(page, /(?:localStorage|sessionStorage|mockStudent|demoStudent)/);
});

test("native student enrollment remains scoped and denied until tenant is active", async () => {
  const [authorization, context, action, acceptance, studentRequest] = await Promise.all([
    read("apps/platform/app/Http/Middleware/RequireTenantAccess.php"),
    read("apps/platform/app/Http/Middleware/ResolveTenantContext.php"),
    read("apps/platform/app/Domain/Sis/Actions/EnrollStudent.php"),
    read("apps/platform/tests/Feature/FreshSchoolOnboardingTest.php"),
    read("apps/platform/app/Http/Requests/EnrollStudentRequest.php"),
  ]);
  assert.match(context, /where\('status', 'active'\)/);
  assert.match(authorization, /tenant:access|tenant:/);
  assert.match(action, /pg_advisory_xact_lock/);
  assert.match(action, /request_fingerprint/);
  assert.match(studentRequest, /academic_section_id/);
  assert.match(studentRequest, /student_number_sequence_id/);
  assert.match(acceptance, /boots tenant numbering and enrolls a newly entered student/);
  assert.match(acceptance, /assertJsonPath\('data.attributes.totals.active_enrollments', 1\)/);
});
