import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [
  user,
  migration,
  command,
  bootstrapAction,
  issueAction,
  appProvider,
  routes,
  appBootstrap,
  panel,
  tenantAccess,
  tenantMembership,
  invitationAccess,
  featureTests,
  openapi,
  typescript,
] = await Promise.all([
  "apps/platform/app/Models/User.php",
  "apps/platform/database/migrations/2026_08_01_000000_secure_authentication_boundary.php",
  "apps/platform/app/Console/Commands/BootstrapPlatformOwner.php",
  "apps/platform/app/Domain/Authentication/Actions/BootstrapPlatformOwner.php",
  "apps/platform/app/Domain/Authentication/Actions/IssueAccessToken.php",
  "apps/platform/app/Providers/AppServiceProvider.php",
  "apps/platform/routes/api.php",
  "apps/platform/bootstrap/app.php",
  "apps/platform/app/Providers/Filament/PlatformPanelProvider.php",
  "apps/platform/app/Http/Middleware/RequireTenantAccess.php",
  "apps/platform/app/Http/Middleware/RequireTenantMembership.php",
  "apps/platform/app/Http/Middleware/RequireInvitationAccess.php",
  "apps/platform/tests/Feature/AuthenticationBoundaryTest.php",
  "packages/api-contracts/openapi.yaml",
  "packages/api-contracts/generated/typescript/authentication-client.ts",
].map(read));

test("Sanctum tokens and authentication evidence have durable fail-closed storage", () => {
  assert.match(user, /use HasApiTokens;/);
  assert.match(user, /platform_mfa_secret' => 'encrypted'/);
  assert.match(user, /platform_mfa_last_used_step/);
  assert.match(migration, /Schema::create\('personal_access_tokens'/);
  assert.match(migration, /uuidMorphs\('tokenable'\)/);
  assert.match(migration, /Schema::create\('authentication_events'/);
  assert.match(migration, /authentication_events_append_only/);
  assert.match(migration, /BEFORE UPDATE OR DELETE/);
});

test("first owner bootstrap accepts secrets only interactively or through stdin", () => {
  assert.match(command, /--credentials-stdin/);
  assert.doesNotMatch(command, /--password=/);
  assert.doesNotMatch(command, /--totp-secret=/);
  assert.match(bootstrapAction, /pg_advisory_xact_lock/);
  assert.match(bootstrapAction, /pg_advisory_xact_lock[\s\S]*where\('platform_role', 'platform_super_admin'\).*exists/s);
  assert.match(bootstrapAction, /platform_mfa_verified_at/);
  assert.match(bootstrapAction, /recovery_codes/);
});

test("token issuance is expiring, MFA-scoped, rate limited and tenant bound", () => {
  assert.match(routes, /v1\/auth/);
  assert.match(routes, /throttle:auth-token/);
  assert.match(routes, /auth:sanctum/);
  assert.match(routes, /platform\.operator/);
  assert.match(appBootstrap, /RequirePlatformOperator/);
  assert.match(issueAction, /platform:operator/);
  assert.match(issueAction, /platform-role:/);
  assert.match(issueAction, /tenant:\{\$tenantId\}/);
  assert.match(issueAction, /identity:mfa:enroll/);
  assert.match(issueAction, /CarbonImmutable::now\(\)->addMinutes/);
  assert.match(issueAction, /failed_authentication_count/);
  assert.match(issueAction, /attempts >= 10/);
  assert.match(issueAction, /provided credentials or access context are invalid/);
  for (const middleware of [tenantAccess, tenantMembership, invitationAccess]) {
    assert.match(middleware, /tokenCan\('tenant:'/);
  }
});

test("platform browser sessions require a fresh second factor", () => {
  assert.match(panel, /RequirePlatformMfaSession::class/);
  assert.match(user, /isPlatformOperatorReady/);
  assert.match(user, /isPlatformIdentity/);
  assert.match(appProvider, /Gate::before/);
  assert.match(appProvider, /isPlatformIdentity\(\)[\s\S]*! \$user->isPlatformOperatorReady\(\)/);
});

test("contracts and executable attacks cover issuance, revocation and cross-tenant denial", () => {
  for (const path of ["/api/v1/auth/school-contexts", "/api/v1/auth/tokens", "/api/v1/auth/token", "/api/v1/auth/me"]) {
    assert.ok(openapi.includes(path), path);
    assert.ok(typescript.includes(path), path);
  }
  assert.match(routes, /school-contexts[\s\S]*schoolContexts/);
  assert.match(featureTests, /discovers only the institution contexts/);
  assert.match(featureTests, /tenant\.currency', 'PKR'/);
  assert.match(featureTests, /already been bootstrapped/);
  assert.match(featureTests, /mfa_code' => '000000'/);
  assert.match(featureTests, /replay-attempt[\s\S]*assertUnprocessable/);
  assert.match(featureTests, /tenantB[\s\S]*assertForbidden/);
  assert.match(featureTests, /assertDatabaseCount\('personal_access_tokens', 0\)/);
});
