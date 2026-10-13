import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const read = (p) => readFile(new URL("../" + p, import.meta.url), "utf8");

test("operational school tokens use verified one-time tenant MFA while bootstrap remains restricted", async () => {
 const [issue, factor, migration, screen, tests, discover] = await Promise.all([
  "apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php",
  "apps/platform/app/Domain/Authentication/Support/TenantMfaAuthenticator.php",
  "apps/platform/database/migrations/2026_10_13_190000_add_tenant_mfa_login_replay_counter.php",
  "apps/platform/resources/js/pages/school-day-one.tsx",
  "apps/platform/tests/Feature/FreshSchoolOwnerClaimTest.php",
  "apps/platform/app/Domain/Authentication/Actions/DiscoverSchoolContexts.php",
 ].map(read));
 assert.match(issue, /tenantMfa->verify/);
 assert.match(issue, /membership_mfa_incomplete/);
 assert.match(issue, /'mfa_failed'/);
 assert.match(issue, /'identity:mfa:enroll'/);
 assert.match(factor, /lockForUpdate/);
 assert.match(factor, /last_used_login_step/);
 assert.match(factor, /hash_equals/);
 assert.match(factor, /revoked_at/);
 assert.match(migration, /Schema::table\('mfa_enrollments'/);
 assert.match(screen, /mfa_code: mfaCode\.trim\(\)/);
 assert.match(screen, /Authenticator code/);
 assert.match(discover, /hasVerifiedEnrollment/);
 assert.match(tests, /captured TOTP is spent/);
 assert.doesNotMatch(screen, /localStorage|sessionStorage/);
});
