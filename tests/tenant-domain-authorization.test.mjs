import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const [provider, runtimeIsolation, user, middleware, supportAccess] = await Promise.all([
  readFile(new URL("apps/platform/app/Providers/AppServiceProvider.php", root), "utf8"),
  readFile(new URL("apps/platform/tests/Feature/RuntimeIsolationTest.php", root), "utf8"),
  readFile(new URL("apps/platform/app/Models/User.php", root), "utf8"),
  readFile(new URL("apps/platform/app/Http/Middleware/RequireTenantAccess.php", root), "utf8"),
  readFile(new URL("apps/platform/app/Support/Tenancy/TenantSupportAccess.php", root), "utf8"),
]);

test("sensitive tenant-domain gates use selected-membership permissions only", () => {
  const tenantDomainSection = provider
    .split("            'wellbeing.read',")[1]
    .split("        Gate::define(\n            'platform.support.approve'")[0];

  assert.ok(tenantDomainSection, "tenant-domain gate section");
  assert.doesNotMatch(tenantDomainSection, /platform_role/);
  for (const permission of [
    "wellbeing.clinical",
    "family_engagement.appeal",
    "campus_safety.approve",
    "career.approve",
    "curriculum.lesson.approve",
  ]) {
    assert.match(tenantDomainSection, new RegExp(permission.replaceAll(".", "\\.")));
  }
  assert.match(tenantDomainSection, /hasTenantPermission/);
});

test("platform superadmin tenant authority requires the request-scoped approved support grant", () => {
  const permissionMethod = user
    .split("    public function hasTenantPermission")[1]
    .split("\n    }", 1)[0];

  assert.doesNotMatch(permissionMethod, /platform_super_admin'[\s\S]*return true/);
  assert.match(permissionMethod, /TenantSupportAccess::class/);
  assert.match(middleware, /TenantSupportAccess::class\)->approve/);
  assert.match(supportAccess, /hash_equals\(\$this->approvedTenantId, \$tenantId\)/);
});

test("executable PostgreSQL suite covers a global-role to limited foreign-membership attack", () => {
  assert.match(runtimeIsolation, /platform_role' => 'teacher'/);
  assert.match(runtimeIsolation, /role_key' => 'guardian'/);
  assert.match(runtimeIsolation, /permissions' => json_encode\(\['family_engagement\.read'\]/);
  for (const permission of [
    "curriculum.lesson.deliver",
    "wellbeing.clinical",
    "campus_safety.command",
    "career.placement",
  ]) {
    assert.match(runtimeIsolation, new RegExp(`denies\\('${permission.replaceAll(".", "\\.")}'\\)`));
  }
  assert.match(runtimeIsolation, /curriculum-quality\/catalog'[\s\S]*assertForbidden/);
  assert.match(runtimeIsolation, /platform_super_admin'[\s\S]*denies\('curriculum\.manage'\)/);
  assert.match(runtimeIsolation, /TenantSupportAccess::class\)->approve/);
});
