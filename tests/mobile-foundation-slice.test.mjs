import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileMobileFoundationExport } from "../tools/data-reconciliation/reconcile_mobile_foundation.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  shell,
  productData,
  workspace,
  delivery,
  flutterApp,
  flutterHome,
  syncEngine,
  secureVault,
  migration,
  routes,
  openapi,
  webClient,
  dartClient,
  registerInstallation,
  bootstrap,
  checkpoint,
  commands,
  push,
  revoke,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("../app/platform-shell.tsx"),
  read("../app/product-data.ts"),
  read("../app/mobile-workspace.tsx"),
  read("../app/delivery-data.ts"),
  read("../apps/mobile/lib/app.dart"),
  read("../apps/mobile/lib/features/home/mobile_home_shell.dart"),
  read("../apps/mobile/lib/core/sync/mobile_sync_engine.dart"),
  read("../apps/mobile/lib/core/security/secure_session_vault.dart"),
  read("../apps/platform/database/migrations/2026_07_29_000000_create_mobile_foundation.php"),
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/mobile-foundation-client.ts"),
  read("../apps/mobile/lib/api/generated/mobile_foundation_api.dart"),
  read("../apps/platform/app/Domain/Mobile/Actions/RegisterMobileInstallation.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/CreateMobileBootstrap.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/RecordMobileSyncCheckpoint.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/QueueMobileCommandBatch.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/RegisterMobilePushSubscription.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/RevokeMobileInstallation.php"),
  read("../docs/PHASE_9_ACCEPTANCE.md"),
  read("../docs/migration/PHASE_9_FLUTTER_MOBILE_MAP.md"),
  read("../tools/data-reconciliation/fixtures/smart-school-mobile-foundation-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("mobile sidebar module opens the dedicated Phase 9 command center", () => {
  assert.match(shell, /import MobileWorkspace/);
  assert.match(shell, /const isMobileSuite = active === "mobile-apps"/);
  assert.match(shell, /<MobileWorkspace/);
  assert.match(productData, /id: "mobile-apps"/);
  for (const label of ["App preview", "Role matrix", "Offline sync", "Devices & push", "Parity"]) {
    assert.match(workspace, new RegExp(label));
  }
  assert.match(workspace, /Source implemented · device proof pending/);
  assert.match(delivery, /title: "Flutter mobile rebuild"[\s\S]*status: "In progress"/);
});

test("clean Flutter source contains student, guardian and teacher experiences without copied credentials", () => {
  assert.match(flutterApp, /SchoolMobileApp/);
  for (const role of ["MobileRole.student", "MobileRole.guardian", "MobileRole.teacher"]) {
    assert.match(flutterHome, new RegExp(role.replace(".", "\\.")));
  }
  assert.match(flutterHome, /Simulate offline mode/);
  assert.match(secureVault, /SecureSessionVault/);
  assert.match(secureVault, /Future<void> clear/);
  assert.doesNotMatch(`${flutterApp}\n${flutterHome}\n${secureVault}`, /google-services|firebase_config|AIza|http:\/\/|https:\/\//i);
});

test("mobile schema forces tenant RLS across device, session, sync, push and bundle records", () => {
  for (const table of [
    "mobile_device_installations",
    "mobile_sessions",
    "mobile_sync_checkpoints",
    "mobile_sync_commands",
    "mobile_push_subscriptions",
    "mobile_offline_bundles",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("device registration binds hashes, attestation and user-owned revocation", () => {
  assert.match(registerInstallation, /device_reference_hash/);
  assert.match(registerInstallation, /device_public_key_hash/);
  assert.match(registerInstallation, /Mobile installation identity was replayed with different device evidence/);
  assert.match(registerInstallation, /'trust_state' => \$attested \? 'trusted' : 'limited'/);
  assert.match(revoke, /A user may revoke only their own mobile installation/);
  assert.match(revoke, /MobileSession::query/);
  assert.match(revoke, /MobilePushSubscription::query/);
  assert.match(revoke, /'trust_state' => 'revoked'/);
});

test("bootstrap is least privilege and offline sync rejects unapproved writes and backwards cursors", () => {
  for (const role of ["student", "guardian", "teacher"]) assert.match(bootstrap, new RegExp(`'${role}'`));
  assert.match(bootstrap, /ROLE_CAPABILITIES/);
  assert.match(checkpoint, /ALLOWED_COLLECTIONS/);
  assert.match(checkpoint, /Mobile sync sequence cannot move backwards/);
  assert.match(checkpoint, /A stale mobile cursor cannot replace a newer checkpoint/);
  assert.match(commands, /ALLOWED_COMMANDS/);
  assert.match(commands, /Mobile command type is not allowlisted/);
  assert.match(commands, /idempotency_key/);
  assert.match(commands, /payload_checksum/);
  assert.match(syncEngine, /Server sequence cannot move backwards/);
  assert.match(syncEngine, /Command is not allowlisted for offline sync/);
});

test("push registration stores consent and secret references instead of raw push tokens", () => {
  assert.match(push, /token_reference_hash/);
  assert.match(push, /token_secret_reference/);
  assert.match(push, /consent_basis/);
  assert.match(migration, /quiet_hours_start/);
  assert.match(migration, /quiet_hours_end/);
  assert.doesNotMatch(push, /push_token['"]\s*=>|fcm_token['"]\s*=>/);
});

test("Laravel routes, OpenAPI, TypeScript and Dart mobile clients stay aligned", () => {
  const paths = [
    "/api/v1/mobile/installations",
    "/api/v1/mobile/installations/{installation}/bootstrap",
    "/api/v1/mobile/installations/{installation}/sync/pull",
    "/api/v1/mobile/installations/{installation}/sync/commands",
    "/api/v1/mobile/installations/{installation}/push-subscriptions",
  ];
  for (const path of paths) assert.match(openapi, new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{")));
  for (const route of ["mobile/installations", "sync/pull", "sync/commands", "push-subscriptions"]) {
    assert.match(routes, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const method of ["registerInstallation", "bootstrap", "pullSync", "queueCommands", "registerPushSubscription", "revokeInstallation"]) {
    assert.match(webClient, new RegExp(method));
    assert.match(dartClient, new RegExp(method));
  }
});

test("mobile reconciliation is deterministic and source fixture is rehearsal ready", () => {
  const first = reconcileMobileFoundationExport(fixture);
  const second = reconcileMobileFoundationExport(structuredClone(fixture));
  assert.deepEqual(first, second);
  assert.equal(first.report_version, "phase-9-mobile-completion-v2");
  assert.equal(first.summary.source_rows, 27);
  assert.equal(first.summary.passed_checks, 12);
  assert.equal(first.summary.blocking_items, 0);
  assert.equal(first.summary.ready_for_rehearsal, true);
  assert.match(first.source_checksum, /^[a-f0-9]{64}$/);
});

test("reconciliation blocks raw credentials, duplicate commands, backwards cursors and unsafe bundles", () => {
  const duplicate = structuredClone(fixture);
  duplicate.commands[1].idempotency_key = duplicate.commands[0].idempotency_key;
  duplicate.checkpoints[1].from_server_sequence = 80;
  duplicate.offline_bundles[0].byte_size = 60_000_000;
  const report = reconcileMobileFoundationExport(duplicate);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "duplicate_mobile_identity"));
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_or_backwards_mobile_cursor"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_mobile_offline_bundle"));

  const raw = structuredClone(fixture);
  raw.push_subscriptions[0].push_token = "forbidden";
  assert.throws(
    () => reconcileMobileFoundationExport(raw),
    /Direct identifiers or raw mobile credentials are forbidden/,
  );
  assert.match(acceptance, /Phase 9 must not be marked complete/);
  assert.match(migrationMap, /Legacy archive stays quarantined|archive is an evidence source/);
});
