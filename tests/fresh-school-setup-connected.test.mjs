import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { spawnSync } from "node:child_process";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");
const [routes, controller, status, component, runtime, contract, mobile] = await Promise.all([
  read("apps/platform/app/Providers/PlatformAdminRouteServiceProvider.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/FreshSchoolSetupController.php"),
  read("apps/platform/app/Domain/Onboarding/Support/FreshSchoolSetupStatus.php"),
  read("app/platform-admin/fresh-school-setup.tsx"), read("app/platform-admin-runtime.ts"),
  read("packages/api-contracts/openapi.yaml"), read("apps/mobile/lib/api/generated/platform_fresh_setup_api.dart"),
]);

test("fresh setup is confined to authenticated platform routes and server-owned school scope", () => {
  assert.match(routes, /'auth:sanctum', 'platform\.operator'/);
  assert.match(controller, /where\('data_setup_mode', 'fresh_start'\)/);
  assert.match(controller, /context->initialize\(tenantId: \$tenantId\)/);
  assert.match(controller, /finally[\s\S]*scope->clear\(\)[\s\S]*context->clear\(\)/);
  assert.doesNotMatch(controller, /X-Tenant-ID|X-Support-Session|DISABLE ROW LEVEL SECURITY|BYPASSRLS/);
  for (const action of ["RecordTenantOnboardingStep", "RequestTenantActivation", "ApproveTenantActivation"]) assert.match(controller, new RegExp(action));
  for (const operation of ["recordFreshSchoolSetupStep", "requestFreshSchoolActivation", "approveFreshSchoolActivation"]) assert.match(contract, new RegExp(operation));
  assert.doesNotMatch(mobile, /X-Tenant-ID|importPlan|source_row_count/);
});

test("the UI derives completion and action availability from persisted state", () => {
  assert.match(status, /OnboardingReadiness::assertReady\(\$run\)/);
  assert.match(status, /FreshSchoolDatabase::evidence\(\$run->tenant_id\)/);
  assert.match(component, /setup\.required_steps\.map/);
  assert.match(component, /setup.can_configure_academics/);
  assert.match(component, /runtime.configureFreshAcademics/);
  assert.match(component, /runtime.verifyFreshLaunch/);
  assert.match(component, /Save and verify academic setup/);
  assert.match(component, /Verify launch readiness/);
  assert.match(component, /setup.completed_steps.includes/);
  assert.doesNotMatch(component, /Record reviewed setup evidence/);
  assert.match(component, /request\.can_approve/);
  assert.match(component, /await runtime\.tenant\(tenant\.id\)/);
  assert.match(component, /if \(lock\.current\) return/);
  assert.match(component, /activationKey\.current \?\?=/);
  assert.match(component, /if \(!mounted\.current\) return/);
  assert.doesNotMatch(component, /setOnboardingProgress|advanceActivation|localStorage|sessionStorage/);
  assert.match(runtime, /const freshSetup = new PlatformFreshSetupClient/);
  assert.match(routes, /fresh-setup\/academic-configuration/);
  assert.match(routes, /fresh-setup\/launch-preflight/);
  assert.match(contract, /configureFreshSchoolAcademics/);
  assert.match(contract, /verifyFreshSchoolLaunch/);
  assert.match(mobile, /configureAcademics/);
  assert.match(mobile, /verifyLaunch/);
});

test("typed transport preserves scope, evidence, replay key and bounded errors", () => {
  const probe = `
    import assert from 'node:assert/strict';
    import {PlatformFreshSetupClient, FreshSetupError} from './packages/api-contracts/generated/typescript/platform-fresh-setup-client.ts';
    const calls=[];
    globalThis.fetch=async(url, init)=>{calls.push({url,init});return new Response(JSON.stringify({data:{id:'receipt',status:'pending_approval'}}),{status:201});};
    const client=new PlatformFreshSetupClient('https://school.example.test','synthetic-token');
    await client.requestActivation('school/one','stable-request-key','a'.repeat(64));
    await client.requestActivation('school/one','stable-request-key','a'.repeat(64));
    await client.approveActivation('school/one','request/two');
    assert.equal(calls[0].url,'https://school.example.test/api/v1/platform/tenants/school%2Fone/fresh-setup/activation-requests');
    assert.equal(calls[0].init.headers.authorization,'Bearer synthetic-token');
    assert.equal(calls[0].init.headers['x-tenant-id'],undefined);
    assert.equal(calls[0].init.body,calls[1].init.body);
    assert.ok(calls[2].url.includes('request%2Ftwo/approval'));
    assert.equal(JSON.parse(calls[2].init.body).approval_confirmed, true);
    assert.equal(JSON.parse(calls[2].init.body).approval_evidence_checksum, undefined);
    globalThis.fetch=async()=>new Response(JSON.stringify({errors:{approval:['Independent approval required.'],secret:['PRIVATE']}}),{status:422});
    await assert.rejects(()=>client.approveActivation('one','two','b'.repeat(64)),e=>e instanceof FreshSetupError&&e.status===422&&e.message==='Independent approval required.');
    globalThis.fetch=async()=>new Response(JSON.stringify({message:'PRIVATE STACK TRACE'}),{status:500});
    await assert.rejects(()=>client.requestActivation('one','stable-request-key','a'.repeat(64)),e=>e.status===500&&!e.message.includes('PRIVATE'));
    console.log('Transport behavioral checks passed');
  `;
  const result = spawnSync(process.execPath, ["--experimental-transform-types", "--input-type=module", "-e", probe], { cwd: root, encoding: "utf8" });
  assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`);
});
