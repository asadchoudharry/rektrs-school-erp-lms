import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const read = (p) => readFile(new URL("../" + p, import.meta.url), "utf8");

test("operational school tokens use verified one-time tenant MFA while bootstrap remains restricted", async () => {
 const [issue, factor, migration, screen, tests, discover, shell, schoolSession] = await Promise.all([
  "apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php",
  "apps/platform/app/Domain/Authentication/Support/TenantMfaAuthenticator.php",
  "apps/platform/database/migrations/2026_10_13_190000_add_tenant_mfa_login_replay_counter.php",
  "apps/platform/resources/js/pages/school-day-one.tsx",
  "apps/platform/tests/Feature/FreshSchoolOwnerClaimTest.php",
  "apps/platform/app/Domain/Authentication/Actions/DiscoverSchoolContexts.php",
  "app/school-app-shell.tsx",
  "app/school-session.tsx",
 ].map(read));
 assert.match(issue, /tenantMfa->verify/);
 assert.match(issue, /membership_mfa_incomplete/);
 assert.match(issue, /'mfa_failed'/);
 assert.match(issue, /'identity:mfa:enroll'/);
 assert.match(factor, /lockForUpdate/);
 assert.match(factor, /MfaEnrollment::withoutGlobalScopes\(\)/);
 assert.doesNotMatch(factor, /MfaEnrollment::query\(\)/);
 assert.match(factor, /last_used_login_step/);
 assert.match(factor, /hash_equals/);
 assert.match(factor, /revoked_at/);
 assert.match(migration, /Schema::table\('mfa_enrollments'/);
 assert.match(screen, /mfa_code: mfaCode\.trim\(\)/);
 assert.match(screen, /Authenticator code \(if enabled\)/);
 assert.doesNotMatch(screen, /<input required type="text" inputMode="numeric" pattern="\[0-9\]\{6\}"/);
 assert.match(discover, /hasVerifiedEnrollment/);
 assert.match(discover, /'user_id'/);
 assert.doesNotMatch(discover, /'failed_authentication_count'\s*=>\s*0/);
 assert.match(tests, /Password-only discovery must neither bypass MFA/);
 assert.match(tests, /captured TOTP is spent/);
 assert.match(shell, /Authenticator code/);
 assert.match(shell, /Required for school owners and admins/);
 assert.match(schoolSession, /mfa_code: credentials.mfaCode.trim\(\)/);
 assert.match(schoolSession, /School sign-in was not verified/);
 const selectedColumns = discover.split("->first([")[1]?.split("]);")[0] ?? "";
 assert.match(selectedColumns, /'user_id'/);
 assert.match(discover, /Context discovery proves a password, not the second factor/);
 assert.doesNotMatch(screen, /localStorage|sessionStorage/);
});
