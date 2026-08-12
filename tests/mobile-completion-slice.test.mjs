import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileMobileFoundationExport } from "../tools/data-reconciliation/reconcile_mobile_foundation.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  workspace,
  delivery,
  migration,
  routes,
  controller,
  openapi,
  webClient,
  dartClient,
  deepLinkAction,
  verifyDeepLink,
  mediaAction,
  releaseMedia,
  backgroundAction,
  releaseAction,
  releaseApproval,
  trustRuntime,
  deepLinkGuard,
  governedMedia,
  backgroundPolicy,
  accessibility,
  releaseGate,
  journeyRegistry,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("../app/mobile-workspace.tsx"),
  read("../app/delivery-data.ts"),
  read("../apps/platform/database/migrations/2026_07_29_010000_complete_mobile_release_boundary.php"),
  read("../apps/platform/routes/api.php"),
  read("../apps/platform/app/Http/Controllers/Api/V1/Mobile/MobileOperationsController.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/mobile-foundation-client.ts"),
  read("../apps/mobile/lib/api/generated/mobile_foundation_api.dart"),
  read("../apps/platform/app/Domain/Mobile/Actions/CreateMobileDeepLinkHandoff.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/VerifyMobileDeepLinkServerEvent.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/RegisterMobileMediaUpload.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/ReleaseScannedMobileMedia.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/QueueMobileBackgroundJob.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/RecordMobileReleaseArtifact.php"),
  read("../apps/platform/app/Domain/Mobile/Actions/ApproveMobileReleaseArtifact.php"),
  read("../apps/mobile/lib/core/security/mobile_trust_runtime.dart"),
  read("../apps/mobile/lib/core/navigation/mobile_deep_link_guard.dart"),
  read("../apps/mobile/lib/core/media/governed_media_upload.dart"),
  read("../apps/mobile/lib/core/sync/background_sync_policy.dart"),
  read("../apps/mobile/lib/core/accessibility/mobile_accessibility_profile.dart"),
  read("../apps/mobile/lib/core/release/mobile_release_gate.dart"),
  read("../apps/mobile/lib/features/journeys/mobile_journey_registry.dart"),
  read("../docs/PHASE_9_ACCEPTANCE.md"),
  read("../docs/migration/PHASE_9_FLUTTER_MOBILE_MAP.md"),
  read("../tools/data-reconciliation/fixtures/smart-school-mobile-foundation-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("mobile command center exposes completion journeys and keeps runtime blockers visible", () => {
  for (const label of ["Handoffs & media", "Release readiness", "89/89", "Connected UI ready"]) {
    assert.match(workspace, new RegExp(label.replace("/", "\\/")));
  }
  assert.match(workspace, /Client callback ignored as payment truth/);
  assert.match(workspace, /Runtime pending/);
  assert.match(delivery, /title: "Flutter mobile rebuild"[\s\S]*status: "In progress"/);
  assert.match(delivery, /Source completion is not a signed mobile release|real Keychain\/Keystore/);
});

test("completion migration creates five tenant-isolated release-boundary tables", () => {
  for (const table of [
    "mobile_deep_link_handoffs",
    "mobile_media_uploads",
    "mobile_background_jobs",
    "mobile_journey_acceptances",
    "mobile_release_artifacts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("deep-link handoffs are allowlisted and payment truth can only come from a server webhook", () => {
  assert.match(deepLinkAction, /ALLOWED_ROUTES/);
  assert.match(deepLinkAction, /'truth_source' => 'server_pending'/);
  assert.match(deepLinkAction, /'status' => 'pending'/);
  assert.match(verifyDeepLink, /verify-server-event/);
  assert.match(verifyDeepLink, /'truth_source' => 'server_webhook'/);
  assert.match(deepLinkGuard, /A client callback cannot settle a mobile payment/);
  assert.doesNotMatch(deepLinkAction, /client_success|client_callback.*consumed/i);
});

test("mobile media is checksum bounded, size limited and quarantined until a trusted scan", () => {
  assert.match(mediaAction, /ALLOWED_PURPOSES/);
  assert.match(mediaAction, /ALLOWED_MIME_TYPES/);
  assert.match(mediaAction, /'scan_status' => 'pending'/);
  assert.match(mediaAction, /'status' => 'quarantined'/);
  assert.match(releaseMedia, /scanResult === 'passed' \? 'ready' : 'rejected'/);
  assert.match(governedMedia, /Unscanned mobile media cannot leave quarantine/);
  assert.match(governedMedia, /maxBytes = 26214400/);
});

test("background execution is allowlisted, idempotent, retry bounded and expiring", () => {
  assert.match(backgroundAction, /ALLOWED_TASKS/);
  assert.match(backgroundAction, /idempotency_key/);
  assert.match(backgroundAction, /'attempt_count' => 0/);
  assert.match(backgroundPolicy, /maxAttempts = 5/);
  assert.match(backgroundPolicy, /maxLifetime = const Duration\(hours: 24\)/);
  assert.match(backgroundPolicy, /MobileNetworkConstraint\.unmetered/);
});

test("Flutter trust and accessibility seams cover secrets, biometrics, attestation, RTL and dynamic type", () => {
  for (const contract of ["PlatformSecretStore", "BiometricUnlockGate", "DeviceAttestationAdapter", "MobileTrustRuntime"]) {
    assert.match(trustRuntime, new RegExp(contract));
  }
  assert.match(trustRuntime, /deleteAllForInstallation/);
  assert.match(accessibility, /supportedLanguageCodes = \{'en', 'ur', 'ar'\}/);
  assert.match(accessibility, /TextDirection\.rtl/);
  assert.match(accessibility, /textScale\.clamp\(1\.0, 2\.0\)/);
});

test("journey register reconciles all 89 legacy screens without treating screens as architecture", () => {
  for (const count of [14, 27, 23, 12, 13]) {
    assert.match(journeyRegistry, new RegExp(`legacyScreenCount: ${count}`));
  }
  assert.match(journeyRegistry, /mappedLegacyScreens != 89/);
  assert.match(journeyRegistry, /JourneyRuntimeState\.sourceAccepted/);
  assert.match(migrationMap, /89-screen journey/);
});

test("release evidence requires privacy, SBOM, accessibility, platform signing and maker-checker", () => {
  assert.match(releaseAction, /privacy_manifest_checksum/);
  assert.match(releaseAction, /sbom_checksum/);
  assert.match(releaseAction, /accessibility_report_checksum/);
  assert.match(releaseAction, /'status' => 'source_ready'/);
  assert.match(releaseApproval, /Release preparation and approval require different actors/);
  assert.match(releaseApproval, /Verified platform signing evidence is required/);
  assert.match(releaseGate, /preparedByHash != evidence\.approvedByHash/);
  assert.match(acceptance, /Source-ready release evidence is not store-ready evidence/);
});

test("Laravel routes, OpenAPI and both generated clients expose the same completion operations", () => {
  const paths = [
    "/api/v1/mobile/installations/{installation}/deep-link-handoffs",
    "/api/v1/mobile/installations/{installation}/media-uploads",
    "/api/v1/mobile/installations/{installation}/background-jobs",
    "/api/v1/mobile/release-artifacts",
  ];
  for (const path of paths) assert.match(openapi, new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{")));
  for (const route of ["deep-link-handoffs", "media-uploads", "background-jobs", "release-artifacts"]) {
    assert.match(routes, new RegExp(route));
  }
  for (const method of ["createDeepLinkHandoff", "registerMediaUpload", "queueBackgroundJob", "recordReleaseArtifact"]) {
    assert.match(controller + webClient + dartClient, new RegExp(method));
  }
});

test("expanded reconciliation passes 27 rows and 12 controls, then blocks forged runtime evidence", () => {
  const report = reconcileMobileFoundationExport(fixture);
  assert.equal(report.report_version, "phase-9-mobile-completion-v2");
  assert.equal(report.summary.source_rows, 27);
  assert.equal(report.summary.passed_checks, 12);
  assert.equal(report.summary.blocking_items, 0);

  const forged = structuredClone(fixture);
  forged.deep_link_handoffs[0].status = "consumed";
  forged.deep_link_handoffs[0].truth_source = "client_callback";
  forged.media_uploads[0].status = "ready";
  forged.background_jobs[0].task_type = "arbitrary.execute";
  forged.release_artifacts[0].status = "approved";
  forged.release_artifacts[0].approved_by_hash = forged.release_artifacts[0].prepared_by_hash;
  forged.release_artifacts[0].approved_at = "2026-07-29T04:45:00Z";
  const blocked = reconcileMobileFoundationExport(forged);
  assert.equal(blocked.summary.ready_for_rehearsal, false);
  for (const issue of [
    "unsafe_mobile_deep_link_truth",
    "unsafe_or_unscanned_mobile_media",
    "unsafe_mobile_background_job",
    "unsafe_mobile_release_evidence",
  ]) {
    assert.ok(blocked.review_items.some((item) => item.issue_type === issue));
  }
  assert.match(acceptance, /Phase 9 must not be marked complete/);
});
