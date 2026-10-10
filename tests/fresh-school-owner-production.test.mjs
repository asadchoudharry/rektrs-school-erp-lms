import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { spawnSync } from "node:child_process";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [routes, page, client, issue, middleware, gateway] = await Promise.all([
  read("../apps/platform/routes/web.php"),
  read("../apps/platform/resources/js/pages/fresh-school-owner.tsx"),
  read("../apps/platform/resources/js/lib/owner-onboarding-api.ts"),
  read("../apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php"),
  read("../apps/platform/app/Http/Middleware/RequireTenantMembership.php"),
  read("../docker/gateway/Caddyfile"),
]);

test("production owner page is a real Laravel/Inertia route with client-owned state", () => {
  assert.match(routes, /school-owner\/onboarding/);
  assert.match(routes, /Inertia::render\('fresh-school-owner'\)/);
  assert.match(gateway, /@laravel path/);
  assert.match(gateway, /\/school-owner\/onboarding/);
  assert.match(gateway, /\/build\/\*/);
  for (const action of ["claimSchoolOwner", "issueOwnerMfaToken", "beginOwnerMfa", "verifyOwnerMfa", "revokeOwnerMfaToken"]) {
    assert.match(page, new RegExp(action));
  }
  for (const state of ['"claim"', '"login"', '"enroll"', '"verify"', '"complete"']) assert.match(page, new RegExp(state));
  // Detect executable storage access rather than comments describing our security policy.
  for (const access of [
    /\b(?:window\.)?localStorage\s*(?:\.|\[)/,
    /\b(?:window\.)?sessionStorage\s*(?:\.|\[)/,
    /\bdocument\.cookie\s*=/,
    /\bwindow\.location\.search\s*=/,
  ]) {
    assert.doesNotMatch(page + client, access);
  }
  assert.match(page, /role="alert"/);
  assert.match(page, /recoveryCodes\.map/);
  assert.match(page, /liveSession\.current/);
  assert.match(page, /Already claimed\? Continue with MFA/);
  assert.match(page, /Restart MFA setup/);
});

test("owner MFA session is scoped, minimally privileged and expires before ordinary tenant access", () => {
  assert.match(issue, /'identity:mfa:enroll'/);
  assert.match(issue, /addMinutes\(10\)/);
  assert.match(issue, /'tenant:access'/);
  assert.match(middleware, /'pending_mfa'/);
  assert.match(client, /attrs\.abilities\.includes\("identity:mfa:enroll"\)/);
  assert.match(client, /attrs\.abilities\.includes\("tenant:access"\)/);
  assert.match(client, /credentials: "omit"/);
  assert.match(client, /cache: "no-store"/);
});

test("production onboarding client validates limited MFA token, forbids escalated abilities and handles verification", () => {
  const script = `
    import assert from 'node:assert/strict';
    import {issueOwnerMfaToken, beginOwnerMfa, verifyOwnerMfa, OwnerOnboardingError, ownerTotpSecret} from './apps/platform/resources/js/lib/owner-onboarding-api.ts';
    const id = '12345678-1234-1234-1234-123456789abc';
    const req = {email:'owner@example.test', password:'test-pass', tenant_id:id};
    let requests = [];
    globalThis.fetch=async (url, init) => {requests.push({url,init});return new Response(JSON.stringify({data:{attributes:{tenant_id:id,token:'x'.repeat(64),abilities:['tenant:'+id,'tenant:access','identity:mfa:enroll']}}}),{status:201});};
    await assert.rejects(()=>issueOwnerMfaToken(req),e=>e instanceof OwnerOnboardingError&&e.status===403);
    globalThis.fetch=async (url, init) => {requests.push({url,init});return new Response(JSON.stringify({data:{attributes:{tenant_id:id,token:'x'.repeat(64),abilities:['tenant:'+id,'identity:mfa:enroll']}}}),{status:201});};
    const session=await issueOwnerMfaToken(req);
    assert.equal(session.tenantId,id);
    assert.equal(requests.at(-1).init.headers.authorization,undefined);
    globalThis.fetch=async (url, init) => {requests.push({url,init});return new Response(JSON.stringify({data:{id:'enrollment-1'},meta:{activation_payload:'otpauth://totp/REKTRS?secret=ABCDEFGHIJKLMNOPQRSTUVWXYZ234567&issuer=REKTRS'}}),{status:201});};
    const enrollment=await beginOwnerMfa(session);
    assert.equal(enrollment.id,'enrollment-1');
    assert.equal(requests.at(-1).init.headers.authorization,'Bearer '+session.bearer);
    assert.equal(requests.at(-1).init.headers['x-tenant-id'],id);
    assert.equal(ownerTotpSecret(enrollment.activationPayload),'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567');
    globalThis.fetch=async (url, init) => {requests.push({url,init});return new Response(JSON.stringify({data:{status:'verified'},meta:{replayed:false,recovery_codes:['CODE1234CODE1234']}}),{status:200});};
    const verified=await verifyOwnerMfa(session,enrollment.id,'123456');
    assert.deepEqual(verified.recoveryCodes,['CODE1234CODE1234']);
    globalThis.fetch=async()=>new Response(JSON.stringify({message:'PRIVATE SERVER TRACE'}),{status:500});
    await assert.rejects(()=>issueOwnerMfaToken(req),e=>e.status===500&&!e.message.includes('PRIVATE'));
    console.log('Owner MFA transport verified');
  `;
  const result = spawnSync(process.execPath, ["--experimental-transform-types", "--input-type=module", "-e", script], { cwd: new URL("../", import.meta.url), encoding: "utf8" });
  assert.equal(result.status, 0, result.stdout + "\n" + result.stderr);
});
