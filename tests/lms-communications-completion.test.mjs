import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileLmsCommunicationsExport } from "../tools/data-reconciliation/reconcile_lms_communications.mjs";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 6 completion migration adds interoperability, trust, delivery and artifact tables with forced RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_060000_complete_lms_communications_operations.php",
  );
  for (const table of [
    "learning_artifacts",
    "lms_interoperability_packages",
    "lms_xapi_statements",
    "lms_lti_tool_registrations",
    "lms_lti_launches",
    "learning_discussion_moderation_events",
    "learning_certificate_templates",
    "learning_certificate_issuances",
    "communication_delivery_attempts",
    "learning_realtime_events",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
  assert.match(migration, /secret_reference/);
  assert.doesNotMatch(migration, /client_secret|private_key|access_token|refresh_token/i);
});

test("interoperability catalog explicitly supports SCORM, xAPI and LTI security profiles", async () => {
  const catalog = await text(
    "apps/platform/app/Domain/Learning/Support/LmsInteroperabilityCatalog.php",
  );
  for (const profile of ["scorm_1_2", "scorm_2004_4th", "xapi_1_0_3", "lti_1_3"]) {
    assert.match(catalog, new RegExp(`'${profile}'`));
  }
  assert.match(catalog, /sandboxed_same_origin_disabled/);
  assert.match(catalog, /pseudonymous_hash/);
  assert.match(catalog, /oidc_jwt_jwks_nonce_state/);
  assert.match(catalog, /secret_reference_only/);
});

test("SCORM package import is published-only, replay-safe, quarantined and tenant isolated", async () => {
  const action = await text(
    "apps/platform/app/Domain/Learning/Actions/ImportLmsInteroperabilityPackage.php",
  );
  const approval = await text(
    "apps/platform/app/Domain/Learning/Actions/ApproveLmsInteroperabilityPackage.php",
  );
  const inspector = await text(
    "apps/platform/app/Jobs/Learning/InspectLmsInteroperabilityPackage.php",
  );
  assert.match(action, /authorize\('lms\.interoperability\.import'\)/);
  assert.match(action, /Only a published course accepts an interoperability package/);
  assert.match(action, /where\('package_key'/);
  assert.match(action, /tenants\/%s\/learning\//);
  assert.match(action, /InspectLmsInteroperabilityPackage::dispatch/);
  assert.match(inspector, /active_content_quarantined/);
  assert.match(inspector, /expanded_size_bytes.*2_147_483_648/s);
  assert.match(inspector, /path_traversal_detected/);
  assert.match(inspector, /malware_scan_status.*clean/s);
  assert.match(approval, /Maker-checker control requires a different interoperability approver/);
});

test("xAPI and LTI ingestion protect identities, scores, JWT-era nonces and replays", async () => {
  const xapi = await text(
    "apps/platform/app/Domain/Learning/Actions/IngestLmsXapiStatement.php",
  );
  const lti = await text(
    "apps/platform/app/Domain/Learning/Actions/RecordLtiLaunch.php",
  );
  assert.match(xapi, /authorize\('lms\.xapi\.ingest'\)/);
  assert.match(xapi, /statement identity was replayed with different evidence/);
  assert.match(xapi, /integer basis points from 0 through 10000/);
  assert.match(lti, /authorize\('lms\.lti\.launch'\)/);
  assert.match(lti, /enabled and verified/);
  assert.match(lti, /nonce replay rejected/);
  assert.match(lti, /state_hash/);
  assert.match(lti, /jwt_evidence_checksum/);
  assert.match(lti, /addMinutes\(5\)/);
});

test("discussion moderation and certificate issuance preserve human governance and evidence", async () => {
  const moderation = await text(
    "apps/platform/app/Domain/Learning/Actions/ModerateLearningDiscussionPost.php",
  );
  const certificate = await text(
    "apps/platform/app/Domain/Learning/Actions/IssueLearningCertificate.php",
  );
  assert.match(moderation, /authorize\('lms\.discussions\.moderate'\)/);
  assert.match(moderation, /cannot moderate their own post/);
  assert.match(moderation, /learning_discussion_moderation_events|LearningDiscussionModerationEvent/);
  assert.match(certificate, /authorize\('lms\.certificates\.issue'\)/);
  assert.match(certificate, /Published gradebook evidence is required/);
  assert.match(certificate, /Maker-checker control requires a different certificate issuer/);
  assert.match(certificate, /verification_hash/);
});

test("certificate, realtime and communication workers reinitialize tenant context and retain receipts", async () => {
  const certificate = await text(
    "apps/platform/app/Jobs/Learning/RenderLearningCertificate.php",
  );
  const realtime = await text(
    "apps/platform/app/Jobs/Learning/PublishLearningRealtimeEvent.php",
  );
  const communication = await text(
    "apps/platform/app/Jobs/Communication/DispatchCommunicationDelivery.php",
  );
  for (const worker of [certificate, realtime, communication]) {
    assert.match(worker, /context->initialize/);
    assert.match(worker, /PostgresTenantScope/);
    assert.match(worker, /databaseScope->activate/);
    assert.match(worker, /databaseScope->clear/);
    assert.match(worker, /context->clear/);
  }
  assert.match(certificate, /tenants\/%s\/learning\/certificates\//);
  assert.match(certificate, /cross-tenant storage path/);
  assert.match(realtime, /expires_at\?->isPast/);
  assert.match(realtime, /provider_receipt_hash/);
  assert.match(communication, /quiet|scheduled_for\?->isFuture/);
  assert.match(communication, /provider_message_id_hash/);
  assert.match(communication, /request_checksum/);
});

test("communication planning resolves hashed audiences before channel-specific retry workers", async () => {
  const planner = await text(
    "apps/platform/app/Jobs/Communication/PlanCommunicationCampaignDeliveries.php",
  );
  const registry = await text(
    "apps/platform/app/Domain/Communication/Contracts/CommunicationChannelAdapterRegistry.php",
  );
  const campaign = await text(
    "apps/platform/app/Domain/Communication/Actions/ScheduleCommunicationCampaign.php",
  );
  assert.match(planner, /CommunicationAudienceResolver/);
  assert.match(planner, /destination_hash/);
  assert.match(planner, /Delivery cannot bypass the approved campaign schedule/);
  assert.match(planner, /DispatchCommunicationDelivery::dispatch/);
  assert.match(registry, /forChannel/);
  assert.match(campaign, /PlanCommunicationCampaignDeliveries::dispatch/);
});

test("Phase 6 permissions and replay evidence fail closed across every extension boundary", async () => {
  const provider = await text("apps/platform/app/Providers/AppServiceProvider.php");
  const liveEvent = await text(
    "apps/platform/app/Domain/Learning/Actions/RecordLiveAttendanceEvent.php",
  );
  const realtime = await text(
    "apps/platform/app/Domain/Learning/Actions/QueueLearningRealtimeEvent.php",
  );
  for (const permission of [
    "lms.courses.create",
    "lms.courses.publish",
    "lms.enrollments.manage",
    "lms.submissions.create",
    "lms.gradebook.manage",
    "lms.quiz_attempts.create",
    "live_classes.sessions.manage",
    "live_classes.attendance.ingest",
    "communications.campaigns.create",
    "communications.campaigns.approve",
    "lms.interoperability.import",
    "lms.interoperability.approve",
    "lms.xapi.ingest",
    "lms.lti.launch",
    "lms.discussions.moderate",
    "lms.certificates.issue",
    "lms.realtime.publish",
  ]) {
    assert.match(provider, new RegExp(permission.replaceAll(".", "\\.")));
  }
  assert.match(liveEvent, /replayed with different session or payload evidence/);
  assert.match(realtime, /replayed with different payload evidence/);
  assert.match(realtime, /lms\.realtime\.queued/);
});

test("Phase 6 completion routes, OpenAPI and typed web and Flutter clients remain aligned", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/lms-communications-client.ts",
  );
  const dart = await text(
    "apps/mobile/lib/api/generated/lms_communications_api.dart",
  );
  for (const operation of [
    "importLmsInteroperabilityPackage",
    "decideLmsInteroperabilityPackage",
    "ingestLmsXapiStatement",
    "recordLmsLtiLaunch",
    "moderateLearningDiscussionPost",
    "issueLearningCertificate",
    "queueLearningRealtimeEvent",
  ]) {
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(routes, /interoperability-packages/);
  assert.match(routes, /xapi\/statements/);
  assert.match(routes, /lti\/tools/);
  assert.match(routes, /discussion-posts/);
  assert.match(routes, /certificate-templates/);
  assert.match(routes, /realtime-events/);
  assert.match(dart, /lowercase SHA-256 hash/);
});

test("expanded reconciliation detects extension evidence while preserving a sanitized boundary", async () => {
  const fixture = JSON.parse(
    await text(
      "tools/data-reconciliation/fixtures/smart-school-lms-communications-sanitized-sample.json",
    ),
  );
  const report = reconcileLmsCommunicationsExport(fixture);
  for (const collection of [
    "artifacts",
    "interoperability_packages",
    "xapi_statements",
    "lti_launches",
    "moderation_events",
    "certificate_issuances",
    "delivery_attempts",
    "realtime_events",
  ]) {
    assert.equal(report.observed_counts[collection], 1);
  }
  assert.equal(report.contains_direct_identifiers, false);
  assert.equal(report.summary.checks_total, 10);
  assert.equal(report.summary.review_items, 4);
  assert.equal(report.summary.ready_for_import, false);
  assert.ok(report.checks.some((item) => item.name.includes("artifact storage") && item.status === "passed"));
});

test("interactive workspace and delivery evidence expose the honest Phase 6 completion boundary", async () => {
  const workspace = await text("app/lms-communications-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  const acceptance = await text("docs/PHASE_6_ACCEPTANCE.md");
  const phaseStatus = await text("docs/PHASE_STATUS.md");
  assert.match(workspace, /Extensions & trust/);
  assert.match(workspace, /Learning interoperability/);
  assert.match(workspace, /Discussion moderation/);
  assert.match(workspace, /Certificate trust desk/);
  assert.match(workspace, /Delivery workers/);
  assert.match(delivery, /title: "LMS, live classes & communication"[\s\S]*status: "In progress"/);
  assert.match(acceptance, /source controls and the canonical shared-session[\s\S]*workspace are runtime-verified/i);
  assert.match(phaseStatus, /source completion slice complete/);
  assert.match(acceptance, /provider, approved-data and authenticated[\s\S]*role\/browser acceptance remain pending/i);
  assert.match(acceptance, /official SCORM conformance, xAPI\/LRS and LTI 1\.3/i);
  assert.match(acceptance, /email\/SMS\/WhatsApp\/push delivery adapters/i);
  assert.match(acceptance, /Production posture remains \*\*NO-GO\*\*/i);
});
