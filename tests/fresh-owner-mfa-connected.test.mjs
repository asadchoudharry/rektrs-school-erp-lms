import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL("../" + path, import.meta.url), "utf8");

test("fresh owner MFA page uses restricted tenant login, actual TOTP verifier and one-time recovery codes", async () => {
  const [page, token, access, claim] = await Promise.all([
    read("app/school-owner/mfa/page.tsx"),
    read("packages/api-contracts/generated/typescript/authentication-client.ts"),
    read("packages/api-contracts/generated/typescript/identity-access-client.ts"),
    read("app/school-owner/claim/page.tsx"),
  ]);
  assert.match(page, /discoverSchoolContexts/);
  assert.match(page, /membership\.role_key === "tenant_owner"/);
  assert.match(page, /membership\.access_state === "mfa_enrollment_required"/);
  assert.match(page, /identity:mfa:enroll/);
  assert.match(page, /!issued\.abilities\.includes\("identity:mfa:enroll"\)/);
  assert.match(page, /issued\.abilities\.includes\("tenant:access"\)/);
  assert.match(page, /\.beginMfa\("totp"\)/);
  assert.match(page, /\.verifyMfa\(enrollmentId, otp\)/);
  assert.match(page, /document\.meta\?\.replayed/);
  assert.match(page, /recovery_codes/);
  assert.match(page, /\.revokeCurrent\(restrictedToken\)/);
  assert.match(page, /setPassword\(""/);
  assert.match(page, /setActivationUri\(null\)/);
  assert.doesNotMatch(page, /(?:localStorage|sessionStorage|indexedDB)/);
  assert.doesNotMatch(page, /https:\/\/(?:api\.qrserver|chart\.googleapis)/);
  assert.match(token, /async issueToken/);
  assert.match(access, /beginMfa/);
  assert.match(access, /verifyMfa/);
  assert.match(claim, /window\.location\.assign\("\/school-owner\/mfa"\)/);
});

test("fresh school MFA is linked from both interactive school sign-in surfaces", async () => {
  const [shell, modal, routes] = await Promise.all([
    read("app/school-app-shell.tsx"),
    read("app/shared-school-session-modal.tsx"),
    read("apps/platform/routes/api.php"),
  ]);
  assert.match(shell, /<Link href="\/school-owner\/mfa">Set up school owner authenticator<\/Link>/);
  assert.match(modal, /<Link href="\/school-owner\/mfa">Set up owner MFA<\/Link>/);
  assert.match(routes, /identity\/mfa\/enrollments/);
  assert.match(routes, /tenant\.membership/);
});

test("Laravel fresh school acceptance proves initial restricted identity and post-MFA tenant access", async () => {
  const [testFile, issueToken, verifier] = await Promise.all([
    read("apps/platform/tests/Feature/FreshSchoolOnboardingTest.php"),
    read("apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php"),
    read("apps/platform/app/Domain/Identity/Actions/VerifyMfaEnrollment.php"),
  ]);
  assert.match(testFile, /lets a freshly activated school owner enroll MFA via restricted HTTP token/);
  assert.match(testFile, /assertForbidden\(\)/);
  assert.match(testFile, /mfa_enrollment_required/);
  assert.match(testFile, /role:tenant_owner/);
  assert.match(testFile, /recovery_codes/);
  assert.match(issueToken, /identity:mfa:enroll/);
  assert.match(verifier, /mfa_verified_at/);
});


test("owner permission wildcard opens authorized modules but cannot impersonate a role or tenant session", async () => {
  const [routes, token] = await Promise.all([
    read("app/school-route-access.ts"),
    read("apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php"),
  ]);
  assert.match(token, /"permission:\{\$permission\}"/);
  assert.match(routes, /ability\.startsWith\("permission:"\) && abilities\.includes\("permission:\*"\)/);
  assert.match(routes, /"tenant:access"/);
  assert.match(routes, /"role:student"/);
  assert.match(routes, /"role:guardian"/);
  assert.doesNotMatch(routes, /ability\.startsWith\("role:"\) && abilities\.includes\("permission:\*"\)/);
});
