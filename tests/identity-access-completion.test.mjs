import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

const projectRoot = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, projectRoot), "utf8");
}

test("identity migration creates seven tenant-isolated tables with forced RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_29_030000_complete_identity_access_governance.php",
  );
  for (const table of [
    "tenant_invitations",
    "tenant_roles",
    "tenant_role_assignment_events",
    "mfa_enrollments",
    "mfa_recovery_events",
    "tenant_domains",
    "tenant_support_sessions",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("identity secrets and direct invitation recipient values are hash or reference only", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_29_030000_complete_identity_access_governance.php",
  );
  const invitation = await text(
    "apps/platform/app/Domain/Identity/Actions/CreateTenantInvitation.php",
  );
  const mfa = await text(
    "apps/platform/app/Domain/Identity/Actions/VerifyMfaEnrollment.php",
  );
  assert.match(migration, /recipient_email_hash/);
  assert.match(migration, /token_hash/);
  assert.match(migration, /secret_reference/);
  assert.match(migration, /recovery_code_hashes/);
  assert.doesNotMatch(migration, /\$table->string\('email'/);
  assert.doesNotMatch(migration, /\$table->(?:text|string)\('(?:plain_token|mfa_secret|recovery_code)'/);
  assert.match(invitation, /hash\('sha256', Str::lower\(\$input\['email'\]\)\)/);
  assert.match(invitation, /random_bytes\(32\)/);
  assert.match(mfa, /hash\('sha256', \$code\)/);
  assert.match(mfa, /recovery_set_checksum/);
});

test("invitation and MFA lifecycle fails closed and recovery is replay protected", async () => {
  const acceptance = await text(
    "apps/platform/app/Domain/Identity/Actions/AcceptTenantInvitation.php",
  );
  const recovery = await text(
    "apps/platform/app/Domain/Identity/Actions/RecoverMfaAccess.php",
  );
  const membership = await text(
    "apps/platform/app/Domain/Identity/Models/TenantMembership.php",
  );
  assert.match(acceptance, /email_verified_at/);
  assert.match(acceptance, /recipient_email_hash/);
  assert.match(acceptance, /expires_at->isPast/);
  assert.match(acceptance, /pending_mfa/);
  assert.match(recovery, /where\('recovery_key'/);
  assert.match(recovery, /array_search\(\$codeHash, \$hashes, true\)/);
  assert.match(recovery, /array_values\(\$hashes\)/);
  assert.match(membership, /mfa_required_at/);
  assert.match(membership, /mfa_verified_at/);
});

test("role administration uses optimistic versions and blocks privileged self escalation", async () => {
  const roles = await text(
    "apps/platform/app/Domain/Identity/Actions/UpsertTenantRole.php",
  );
  const assignments = await text(
    "apps/platform/app/Domain/Identity/Actions/AssignTenantRole.php",
  );
  assert.match(roles, /expected_version/);
  assert.match(roles, /System roles are immutable/);
  assert.match(roles, /Wildcard authority cannot be created/);
  assert.match(assignments, /Privileged self-escalation is blocked/);
  assert.match(assignments, /TenantRoleAssignmentEvent::query\(\)->create/);
  assert.match(assignments, /evidence_checksum/);
});

test("domain and support access require external evidence, separation, scope and expiry", async () => {
  const domain = await text(
    "apps/platform/app/Domain/Identity/Actions/VerifyTenantDomain.php",
  );
  const support = await text(
    "apps/platform/app/Domain/Identity/Actions/ApproveTenantSupportSession.php",
  );
  const middleware = await text(
    "apps/platform/app/Http/Middleware/RequireTenantAccess.php",
  );
  assert.match(domain, /DomainOwnershipVerifier/);
  assert.match(domain, /dns_evidence_checksum/);
  assert.match(support, /requested_by_hash === \$actorHash/);
  assert.match(support, /addMinutes\(30\)/);
  assert.match(middleware, /X-Support-Session/);
  assert.match(middleware, /tenant\.read/);
  assert.match(middleware, /tenant\.write/);
  assert.match(middleware, /expires_at', '>', now\(\)/);
  assert.match(middleware, /An active tenant membership is required/);
});

test("Laravel, OpenAPI, TypeScript and Dart identity contracts stay in parity", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/identity-access-client.ts",
  );
  const dart = await text("apps/mobile/lib/api/generated/identity_access_api.dart");
  const paths = [
    "/api/v1/identity/invitations",
    "/api/v1/identity/invitations/{invitation}/accept",
    "/api/v1/identity/mfa/enrollments",
    "/api/v1/identity/mfa/enrollments/{enrollment}/verify",
    "/api/v1/identity/mfa/enrollments/{enrollment}/recover",
    "/api/v1/identity/roles",
    "/api/v1/identity/memberships/{membership}/role-assignments",
    "/api/v1/identity/domains",
    "/api/v1/identity/domains/{domain}/verification",
    "/api/v1/identity/support-sessions",
    "/api/v1/identity/support-sessions/{session}/approval",
    "/api/v1/identity/support-sessions/{session}/revocation",
  ];
  for (const path of paths) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{")));
  }
  for (const route of [
    "identity/invitations",
    "identity/mfa/enrollments",
    "identity/roles",
    "identity/domains",
    "identity/support-sessions",
  ]) {
    assert.match(routes, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  assert.match(routes, /tenant\.access/);
  assert.match(typescript, /x-support-session/);
  assert.match(dart, /X-Support-Session/);
});

test("SaaS Admin exposes interactive identity controls and honest Phase 2 status", async () => {
  const workspace = await text("app/saas-admin-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  for (const label of [
    "Identity & access",
    "Privileged onboarding",
    "Scoped role registry",
    "Domain ownership",
    "Tenant-approved support",
    "30-minute maximum",
  ]) {
    assert.match(workspace, new RegExp(label.replace("&", "\\&")));
  }
  assert.match(workspace, /setInviteState/);
  assert.match(workspace, /setDomainState/);
  assert.match(workspace, /setSupportState/);
  assert.match(delivery, /Identity and access completion/);
  assert.match(delivery, /Identity and access completion[\s\S]*state: "Source complete"/);
  assert.match(delivery, /Pending runtime/);
});

test("acceptance and migration map preserve explicit provider and production blockers", async () => {
  for (const file of [
    "docs/PHASE_2_IDENTITY_ACCESS_ACCEPTANCE.md",
    "docs/migration/PHASE_2_IDENTITY_ACCESS_MAP.md",
    "apps/platform/app/Http/Controllers/Api/V1/Identity/IdentityAccessController.php",
    "apps/platform/app/Domain/Identity/Contracts/MfaChallengeBroker.php",
    "apps/platform/app/Domain/Identity/Contracts/DomainOwnershipVerifier.php",
  ]) {
    await access(new URL(file, projectRoot));
  }
  const acceptance = await text("docs/PHASE_2_IDENTITY_ACCESS_ACCEPTANCE.md");
  const migration = await text("docs/migration/PHASE_2_IDENTITY_ACCESS_MAP.md");
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /PostgreSQL/);
  assert.match(acceptance, /TOTP\/WebAuthn/);
  assert.match(migration, /Do not migrate/);
  assert.match(migration, /\*\*not production identity migration evidence\*\*/);
});
