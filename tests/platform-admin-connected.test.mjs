import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [provider, controller, runtime, client, feature, page, consoleSource, consoleStyles, provisioningUi, provisioningStyles, provisioningController, provisioningAction] = await Promise.all([
  read("apps/platform/app/Providers/PlatformAdminRouteServiceProvider.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/PlatformQueryController.php"),
  read("app/platform-admin-runtime.ts"),
  read("packages/api-contracts/generated/typescript/platform-admin-client.ts"),
  read("apps/platform/tests/Feature/PlatformAdministrationReadTest.php"),
  read("app/platform-admin/page.tsx"),
  read("app/platform-admin/platform-admin-console.tsx"),
  read("app/platform-admin/platform-admin-console.module.css"),
  read("app/platform-admin/tenant-provisioning-panel.tsx"),
  read("app/platform-admin/tenant-provisioning-panel.module.css"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/TenantProvisioningController.php"),
  read("apps/platform/app/Domain/ControlPlane/Actions/ProvisionTenant.php"),
]);

test("platform owner reads are protected by the verified platform operator boundary", () => {
  assert.match(provider, /middleware\(\['api', 'auth:sanctum', 'platform\.operator'\]\)/);
  for (const route of ["overview", "tenants", "plans"]) {
    assert.match(provider, new RegExp(`Route::get\\('${route}`));
  }
  assert.match(provider, /Route::get\('tenants\/\{tenant\}'/);
  assert.doesNotMatch(provider, /tenant\.context/);
});

test("global portfolio child reads retain PostgreSQL RLS instead of privileged access", () => {
  assert.match(controller, /\$this->tenantScope->activate\(\$tenantId\)/);
  assert.match(controller, /finally\s*\{\s*\$this->tenantScope->clear\(\);\s*\}/s);
  assert.match(controller, /DB::table\('institutions'\)/);
  assert.match(controller, /DB::table\('campuses'\)/);
  assert.match(controller, /DB::table\('subscriptions'\)/);
  assert.match(controller, /DB::table\('feature_entitlements'\)/);
  assert.match(controller, /DB::table\('tenant_onboarding_runs'\)/);
  assert.doesNotMatch(controller, /DISABLE ROW LEVEL SECURITY|BYPASSRLS|SET ROLE|superuser/i);
});

test("platform portfolio responses preserve minimum disclosure", () => {
  assert.doesNotMatch(controller, /select\(\[[^\]]*provider_customer_id/s);
  assert.doesNotMatch(controller, /select\(\[[^\]]*provider_subscription_id/s);
  assert.doesNotMatch(controller, /select\(\[[^\]]*requested_by_hash/s);
  assert.doesNotMatch(controller, /select\(\[[^\]]*configuration_checksum/s);
  assert.doesNotMatch(controller, /select\(\[[^\]]*audit_events[^\]]*metadata/s);
  assert.match(controller, /'provider_customer_ids_disclosed' => false/);
  assert.match(controller, /'audit_metadata_disclosed' => false/);
  assert.match(feature, /not->toContain\('provider_customer_id'\)/);
  assert.match(feature, /not->toContain\('metadata'\)/);
});

test("platform owner authentication is global, MFA-bound, revocable and memory-only", () => {
  assert.match(runtime, /mfa_code: credentials\.mfaCode\.trim\(\)/);
  assert.match(runtime, /issued\.tenant_id !== null/);
  assert.match(runtime, /issued\.abilities\.includes\("platform:operator"\)/);
  assert.doesNotMatch(runtime, /tenant_id:/);
  assert.match(runtime, /authentication\.revokeCurrent\(token\)/);
  assert.match(runtime, /accessToken = null/);
  assert.match(runtime, /assertConnected\(\)/);
  assert.doesNotMatch(`${runtime}\n${client}\n${consoleSource}\n${provisioningUi}`, /localStorage|sessionStorage|indexedDB/i);
  assert.doesNotMatch(client, /x-tenant-id/i);
  assert.match(client, /authorization: `Bearer \$\{this\.context\.accessToken\}`/);
});

test("dedicated platform admin route uses live runtime data rather than rehearsal fixtures", () => {
  assert.match(page, /PlatformAdminConsole/);
  assert.match(consoleSource, /connectPlatformAdminRuntime/);
  assert.match(consoleSource, /connected\.overview\(\)/);
  assert.match(consoleSource, /connected\.tenants\(\{ limit: 50 \}\)/);
  assert.match(consoleSource, /connected\.plans\(\)/);
  assert.match(consoleSource, /runtime\.tenant\(selectedTenant\.id\)/);
  assert.match(consoleSource, /await connected\.disconnect\(\)/);
  assert.doesNotMatch(consoleSource, /saas-control-data|mockTenant|mockPlan/i);
  assert.match(consoleStyles, /prefers-reduced-motion/);
  assert.match(consoleStyles, /\.workspaceGrid/);
  assert.match(consoleStyles, /\.tableWrap/);
});

test("tenant provisioning UI invokes the existing idempotent RLS-safe command", () => {
  assert.match(consoleSource, /TenantProvisioningPanel/);
  assert.match(consoleSource, /onProvisioned=\{afterProvisioned\}/);
  assert.match(provisioningUi, /runtime\.provisionTenant\(form, idempotencyKey\)/);
  assert.match(provisioningUi, /crypto\.randomUUID\(\)/);
  assert.match(provisioningUi, /activation is a separate approval workflow/i);
  assert.match(client, /"POST", "\/api\/v1\/platform\/tenants"/);
  assert.match(client, /"Idempotency-Key": idempotencyKey/);
  assert.match(runtime, /provisionTenant: async \(input, idempotencyKey\)/);
  assert.match(provisioningController, /header\('Idempotency-Key'\)/);
  assert.match(provisioningAction, /platform\.tenants\.create/);
  assert.match(provisioningAction, /\$this->databaseScope->activate\(\$tenant->getKey\(\)\)/);
  assert.match(provisioningAction, /finally\s*\{\s*\$this->databaseScope->clear\(\);\s*\}/s);
  assert.match(provisioningAction, /'status' => 'onboarding'/);
  assert.match(provisioningAction, /'status' => 'trialing'/);
  assert.match(provisioningAction, /tenant_onboarding_runs/);
  assert.match(provisioningAction, /platform\.tenant\.provisioned/);
  assert.match(provisioningStyles, /prefers-reduced-motion/);
});
