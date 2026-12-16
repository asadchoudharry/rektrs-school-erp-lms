import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  controller,
  routes,
  gates,
  openapi,
  webClient,
  dartClient,
  webRuntime,
  schoolSession,
  sharedSessionModal,
  workspace,
  connectedFlutter,
  flutterHome,
  secureVault,
  delivery,
  audit,
] = await Promise.all([
  read("../apps/platform/app/Http/Controllers/Api/V1/Mobile/MobileQueryController.php"),
  read("../apps/platform/routes/api.php"),
  read("../apps/platform/app/Providers/AppServiceProvider.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/mobile-foundation-client.ts"),
  read("../apps/mobile/lib/api/generated/mobile_foundation_api.dart"),
  read("../app/mobile-runtime.ts"),
  read("../app/school-session.tsx"),
  read("../app/shared-school-session-modal.tsx"),
  read("../app/mobile-workspace.tsx"),
  read("../apps/mobile/lib/features/journeys/connected_mobile_workspace.dart"),
  read("../apps/mobile/lib/features/home/mobile_home_shell.dart"),
  read("../apps/mobile/lib/core/security/flutter_secure_session_vault.dart"),
  read("../app/delivery-workspace.tsx"),
  read("../docs/FEATURE_COMPLETION_AUDIT.md"),
]);

const operations = [
  ["/api/v1/mobile/overview", "getMobileOverview", "getOverview"],
  ["/api/v1/mobile/installations", "listMobileInstallations", "listInstallations"],
  ["/api/v1/mobile/installations/{installation}/sync-state", "getMobileSyncState", "getSyncState"],
  ["/api/v1/mobile/installations/{installation}/push-state", "getMobilePushState", "getPushState"],
  ["/api/v1/mobile/installations/{installation}/handoffs-media", "getMobileHandoffsMedia", "getHandoffsMedia"],
  ["/api/v1/mobile/journeys", "listMobileJourneys", "listJourneys"],
  ["/api/v1/mobile/release-readiness", "getMobileReleaseReadiness", "getReleaseReadiness"],
];

test("seven mobile reads stay aligned across Laravel, OpenAPI, TypeScript and Dart", () => {
  for (const [path, operation, method] of operations) {
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{")));
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(webClient, new RegExp(`${method}\\(`));
    assert.match(dartClient, new RegExp(`${method}\\(`));
  }
  for (const route of ["mobile/overview", "sync-state", "push-state", "handoffs-media", "mobile/journeys", "mobile/release-readiness"]) {
    assert.match(routes, new RegExp(route.replaceAll("/", "\\/")));
  }
  const operationIds = [...openapi.matchAll(/^      operationId: ([A-Za-z0-9_]+)/gm)].map(([, id]) => id);
  assert.ok(operationIds.length >= operations.length, "OpenAPI must contain the seven declared mobile reads");
  assert.equal(operationIds.length, 521, "OpenAPI operation inventory must match the Delivery Center count");
  assert.equal([...openapi.matchAll(/^    get:\s*$/gm)].length, 128, "OpenAPI GET/read inventory must match the Delivery Center count");
  assert.equal(new Set(operationIds).size, operationIds.length, "OpenAPI operationIds must be unique");
});

test("mobile reads are user-owned, portal-aware and minimum disclosure", () => {
  assert.match(controller, /SisPortalIdentity/);
  assert.match(controller, /TenantMembership/);
  assert.match(controller, /A user may read only their own mobile installation/);
  assert.match(controller, /Portal identities cannot enumerate mobile release evidence/);
  for (const boundary of [
    "device_reference_disclosed",
    "session_token_hashes_disclosed",
    "raw_token_disclosed",
    "secret_reference_disclosed",
    "aggregate_references_disclosed",
    "payload_checksums_disclosed",
    "storage_reference_disclosed",
    "signing_identity_disclosed",
  ]) assert.match(controller, new RegExp(`'${boundary}' => false`));
  assert.doesNotMatch(controller, /select\(\[[^\]]*(device_reference_hash|token_secret_reference|storage_reference|source_checksum)/s);
});

test("mobile permissions are explicitly defined instead of relying on undefined gates", () => {
  for (const ability of [
    "mobile.overview.read", "mobile.installations.read", "mobile.sync.read", "mobile.push.read",
    "mobile.handoffs.read", "mobile.journeys.read", "mobile.releases.read", "mobile.devices.register",
    "mobile.sync.commands", "mobile.push.manage", "mobile.media.create", "mobile.releases.approve",
  ]) assert.match(gates, new RegExp(`'${ability.replaceAll(".", "\\.")}'`));
});

test("web mobile workspace reuses the memory-only shared school session and never falls back after connection", () => {
  assert.match(schoolSession, /school-erp-web-shared-session/);
  assert.match(webRuntime, /mobileRuntimeFromSchoolSession\(session: SchoolSession\)/);
  assert.match(webRuntime, /accessToken: session\.accessToken/);
  assert.match(webRuntime, /tenantId: session\.tenantId/);
  assert.match(webRuntime, /institutionId: session\.institutionId/);
  assert.match(webRuntime, /campusId: session\.campusId/);
  assert.match(workspace, /useSchoolSession/);
  assert.match(workspace, /SharedSchoolSessionModal/);
  assert.match(workspace, /mobileRuntimeFromSchoolSession\(session\)/);
  assert.match(workspace, /await disconnectSchool\(\)/);
  assert.match(sharedSessionModal, /Context UUIDs are selected from the authenticated discovery response instead of being typed manually/);
  assert.doesNotMatch(webRuntime + schoolSession + workspace, /localStorage|sessionStorage|indexedDB/i);
  assert.doesNotMatch(workspace, /connectMobileRuntime|MobileRuntimeCredentials|>Tenant UUID<|>Institution UUID<|>Campus UUID<|Laravel API URL/);
  assert.match(workspace, /Connected mode never substitutes sample rows/);
  assert.match(workspace, /Promise\.allSettled/);
  for (const view of ["ConnectedMobileView", "getSyncState", "getPushState", "getHandoffsMedia", "getReleaseReadiness"]) {
    assert.match(workspace, new RegExp(view));
  }
});

test("Flutter has an injectable connected gateway and platform secure session vault", () => {
  assert.match(connectedFlutter, /MobileFoundationJourneyGateway/);
  assert.match(connectedFlutter, /Future\.wait/);
  assert.match(flutterHome, /MobileJourneyGateway\?/);
  assert.match(flutterHome, /Rehearsal data/);
  assert.match(flutterHome, /API connected/);
  assert.match(secureVault, /FlutterSecureStorage/);
  assert.match(secureVault, /encryptedSharedPreferences: true/);
  assert.match(secureVault, /KeychainAccessibility\.first_unlock_this_device/);
  assert.doesNotMatch(secureVault + flutterHome, /SharedPreferences\.getInstance|firebase_config|google-services|AIza/);
});

test("delivery truth counts mobile as source-connected without claiming device acceptance", () => {
  assert.match(delivery, /521 operations · 128 reads/);
  assert.match(delivery, /9 source-connected verticals/);
  assert.match(audit, /OpenAPI contract declares 521 API operations, including 128 GET\/read operations/);
  assert.match(audit, /Flutter mobile[\s\S]*Seven user-owned and role-scoped reads implemented[\s\S]*Partial connected source adapter/);
  assert.match(audit, /zero modules have passed/);
});

