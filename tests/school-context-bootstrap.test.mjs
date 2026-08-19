import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [action, controller, request, provider, providers, migration, session, shell, authClient] = await Promise.all([
  read("apps/platform/app/Domain/Authentication/Actions/DiscoverSchoolContexts.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Authentication/AccessTokenController.php"),
  read("apps/platform/app/Http/Requests/DiscoverSchoolContextsRequest.php"),
  read("apps/platform/app/Providers/SchoolContextRouteServiceProvider.php"),
  read("apps/platform/bootstrap/providers.php"),
  read("apps/platform/database/migrations/2026_08_19_120000_add_authenticated_membership_discovery_policy.php"),
  read("app/school-session.tsx"),
  read("app/school-app-shell.tsx"),
  read("packages/api-contracts/generated/typescript/authentication-client.ts"),
]);

test("credential-backed school discovery is throttled and returns context metadata only", () => {
  assert.match(provider, /Route::post\('school-contexts'/);
  assert.match(provider, /throttle:auth-token/);
  assert.match(providers, /SchoolContextRouteServiceProvider::class/);
  assert.match(request, /'email' => \['required', 'email:rfc'/);
  assert.match(request, /'password' => \['required', 'string', 'max:4096'\]/);
  assert.match(controller, /credential_retention' => 'none'/);
  assert.match(controller, /school_context_discovery/);
  assert.match(controller, /'contexts' => \$contexts/);
});

test("membership discovery remains RLS-bound to the authenticated user", () => {
  assert.match(migration, /authenticated_user_membership_discovery/);
  assert.match(migration, /app\.authenticated_user_id/);
  assert.match(migration, /FOR SELECT/);
  assert.match(action, /set_config\('app\.authenticated_user_id', \?, true\)/);
  assert.match(action, /TenantMembership::withoutGlobalScopes\(\)/);
  assert.match(action, /where\('user_id', \$user->getKey\(\)\)/);
  assert.match(action, /where\('status', 'active'\)/);
  assert.match(action, /membershipAccessState/);
  assert.doesNotMatch(action, /'permissions'\s*=>/);
});

test("browser login no longer asks the user to type tenant context UUIDs", () => {
  const credentialType = session.match(/export type SchoolSessionCredentials = \{[\s\S]*?\n\};/)?.[0] ?? "";
  assert.match(authClient, /discoverSchoolContexts/);
  assert.match(session, /discover: async \(credentials\)/);
  assert.match(session, /autoSelectSchoolContext/);
  assert.match(session, /selectionExists/);
  assert.match(credentialType, /baseUrl: string/);
  assert.match(credentialType, /email: string/);
  assert.match(credentialType, /password: string/);
  assert.doesNotMatch(credentialType, /tenantId|institutionId|campusId|academicSessionId/);
  assert.doesNotMatch(shell, />Tenant ID</);
  assert.doesNotMatch(shell, />Institution ID</);
  assert.doesNotMatch(shell, />Campus ID</);
  assert.match(shell, /Choose where you want to work/);
  assert.match(shell, /A single unambiguous context is opened automatically/);
  assert.doesNotMatch(session, /localStorage|sessionStorage|indexedDB/i);
});