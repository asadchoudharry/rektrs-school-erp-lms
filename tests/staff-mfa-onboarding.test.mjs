import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");
test("staff MFA permits non-owner memberships awaiting MFA only", async () => {
 const page=await read("app/school-staff/mfa/page.tsx");
 assert.match(page,/function pendingStaff/); assert.match(page,/role_key !== "tenant_owner"/);
 assert.match(page,/access_state === "mfa_enrollment_required"/); assert.match(page,/identity:mfa:enroll/);
 assert.match(page,/beginMfa\("totp"\)/); assert.match(page,/verifyMfa\(enrollmentId, otp\)/);
 assert.match(page,/recovery_codes/); assert.match(page,/school-erp-staff-mfa-enrollment/);
 assert.doesNotMatch(page,/localStorage|sessionStorage/);
});
test("staff claim page uses PreSkool registration structure and both account paths", async () => {
 const page=await read("app/school-staff/claim/page.tsx");
 for(const marker of ["login-wrapper","col-lg-6","col-xl-8 col-md-10 mx-auto p-4","card-body p-4","Register"]) assert.ok(page.includes(marker));
 assert.match(page,/requestEmailProof/); assert.match(page,/acceptExisting/); assert.match(page,/client\(\)\.register/);
 assert.match(page,/school-staff\/mfa/); assert.doesNotMatch(page,/localStorage|sessionStorage/);
});
test("proof mail uses configured transport and invitation-bound mailable", async () => {
 const action=await read("apps/platform/app/Domain/Identity/Actions/RegisterInvitedStaffAccount.php");
 const mail=await read("apps/platform/app/Mail/StaffInvitationProofMail.php");
 const view=await read("apps/platform/resources/views/mail/staff-invitation-proof.blade.php");
 assert.match(action,/SelfServiceMailTransport::available\(\)/); assert.match(action,/StaffInvitationProofMail/);
 assert.match(mail,/Verify your school staff invitation/); assert.match(view,/\{\{ \$verificationProof \}\}/);
});
