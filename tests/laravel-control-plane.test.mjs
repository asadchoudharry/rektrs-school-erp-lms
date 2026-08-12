import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const projectRoot = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, projectRoot), "utf8");
}

test("platform source pins the approved Laravel 13 control-plane stack", async () => {
  const composer = JSON.parse(await text("apps/platform/composer.json"));
  const npm = JSON.parse(await text("apps/platform/package.json"));

  assert.match(composer.require.php, /\^8\.3/);
  assert.match(composer.require["laravel/framework"], /\^13/);
  assert.match(composer.require["filament/filament"], /\^5/);
  assert.match(composer.require["inertiajs/inertia-laravel"], /\^3/);
  assert.match(npm.dependencies.react, /\^19/);
  assert.match(npm.dependencies.tailwindcss, /\^4/);
});

test("tenant provisioning is authorized, idempotent and auditable", async () => {
  const action = await text(
    "apps/platform/app/Domain/ControlPlane/Actions/ProvisionTenant.php",
  );
  const policy = await text("apps/platform/app/Providers/AppServiceProvider.php");

  assert.match(action, /DB::transaction/);
  assert.match(action, /idempotency/i);
  assert.match(action, /AuditEvent::query\(\)->create/);
  assert.match(
    action,
    /owner_invitation_email_hash'\s*=>\s*hash\('sha256', Str::lower\(\$input\['owner_email'\]\)\)/,
  );
  assert.doesNotMatch(action, /'owner_email'\s*=>\s*\$ownerEmail/);
  assert.match(policy, /platform\.tenants\.create/);
});

test("tenant context fails closed and PostgreSQL isolation policy is present", async () => {
  const context = await text(
    "apps/platform/app/Support/Tenancy/RequestTenantContext.php",
  );
  const middleware = await text(
    "apps/platform/app/Http/Middleware/ResolveTenantContext.php",
  );
  const migration = await text(
    "apps/platform/database/migrations/2026_07_27_000000_create_control_plane.php",
  );

  assert.match(context, /LogicException/);
  assert.match(middleware, /PostgresTenantScope/);
  assert.match(middleware, /databaseScope->activate/);
  assert.match(middleware, /databaseScope->clear/);
  assert.match(migration, /tenant_id/);
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("the first control-plane endpoint is documented and source-complete", async () => {
  for (const file of [
    "apps/platform/routes/api.php",
    "apps/platform/app/Http/Controllers/Api/V1/Platform/TenantProvisioningController.php",
    "apps/platform/app/Http/Requests/ProvisionTenantRequest.php",
    "apps/platform/tests/Feature/ProvisionTenantTest.php",
    "packages/api-contracts/openapi.yaml",
  ]) {
    await access(new URL(file, projectRoot));
  }

  const routes = await text("apps/platform/routes/api.php");
  const contract = await text("packages/api-contracts/openapi.yaml");
  assert.match(routes, /prefix\('v1\/platform'\)/);
  assert.match(routes, /post\('tenants'/);
  assert.match(contract, /\/api\/v1\/platform\/tenants:/);
});
