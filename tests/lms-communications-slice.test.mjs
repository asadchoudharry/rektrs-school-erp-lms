import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileLmsCommunicationsExport } from "../tools/data-reconciliation/reconcile_lms_communications.mjs";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 6 migration normalizes learning, live classes and communications with forced tenant RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_050000_create_lms_live_communications.php",
  );
  for (const table of [
    "lms_courses",
    "lms_course_sections",
    "lms_learning_items",
    "lms_enrollments",
    "lms_assignments",
    "lms_submissions",
    "lms_quizzes",
    "lms_quiz_attempts",
    "lms_gradebook_entries",
    "live_provider_profiles",
    "live_class_sessions",
    "live_class_attendance_events",
    "learning_discussions",
    "learning_discussion_posts",
    "communication_campaigns",
    "communication_deliveries",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
  assert.match(migration, /secret_reference/);
  assert.doesNotMatch(migration, /client_secret|refresh_token|private_key|join_url|recording_url/i);
});

test("course graph is checksum-bound, ordered and maker-checker published", async () => {
  const create = await text(
    "apps/platform/app/Domain/Learning/Actions/CreateLmsCourse.php",
  );
  const publish = await text(
    "apps/platform/app/Domain/Learning/Actions/PublishLmsCourse.php",
  );
  assert.match(create, /authorize\('lms\.courses\.create'\)/);
  assert.match(create, /content_checksum' => hash\('sha256'/);
  assert.match(create, /LmsCourseSection::query\(\)->create/);
  assert.match(create, /LmsLearningItem::query\(\)->create/);
  assert.match(publish, /authorize\('lms\.courses\.publish'\)/);
  assert.match(publish, /Maker-checker control requires a different course publisher/);
  assert.match(publish, /requires sections, learning items and a content checksum/);
  assert.match(publish, /lms\.course\.published/);
});

test("enrollments, submissions and quiz attempts are published-only and replay safe", async () => {
  const enrollment = await text(
    "apps/platform/app/Domain/Learning/Actions/EnrollLmsStudent.php",
  );
  const submission = await text(
    "apps/platform/app/Domain/Learning/Actions/SubmitLmsAssignment.php",
  );
  const quiz = await text(
    "apps/platform/app/Domain/Learning/Actions/SubmitLmsQuizAttempt.php",
  );
  assert.match(enrollment, /Only a published course accepts enrollments/);
  assert.match(enrollment, /where\('enrollment_key'/);
  assert.match(enrollment, /replayed' => true/);
  assert.match(submission, /Only a published assignment accepts submissions/);
  assert.match(submission, /An active course enrollment is required/);
  assert.match(submission, /where\('idempotency_key'/);
  assert.match(quiz, /Only a published quiz accepts attempts/);
  assert.match(quiz, /Quiz attempt limit exceeded/);
  assert.match(quiz, /response_checksum/);
});

test("gradebook uses bounded integer basis points and optimistic grading versions", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_050000_create_lms_live_communications.php",
  );
  const grade = await text(
    "apps/platform/app/Domain/Learning/Actions/GradeLmsSubmission.php",
  );
  assert.match(migration, /score_basis_points/);
  assert.doesNotMatch(migration, /decimal\(|float\(|double\(/i);
  assert.match(grade, /between 0 and 10000 basis points/);
  assert.match(grade, /Stale grading version/);
  assert.match(grade, /LmsGradebookEntry::query\(\)->updateOrCreate/);
  assert.match(grade, /lms\.gradebook\.recorded/);
});

test("live sessions use enabled provider profiles, conflict checks and replay-safe attendance events", async () => {
  const schedule = await text(
    "apps/platform/app/Domain/Learning/Actions/ScheduleLiveClass.php",
  );
  const attendance = await text(
    "apps/platform/app/Domain/Learning/Actions/RecordLiveAttendanceEvent.php",
  );
  assert.match(schedule, /live_classes\.sessions\.manage/);
  assert.match(schedule, /provider profile is not enabled/);
  assert.match(schedule, /where\('starts_at', '<'/);
  assert.match(schedule, /where\('ends_at', '>'/);
  assert.match(schedule, /overlapping live class/);
  assert.match(attendance, /live_classes\.attendance\.ingest/);
  assert.match(attendance, /where\('event_key'/);
  assert.match(attendance, /payload_checksum/);
  assert.match(attendance, /replayed' => true/);
});

test("communication campaigns preserve consent, quiet hours, hashing and maker-checker", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_050000_create_lms_live_communications.php",
  );
  const campaign = await text(
    "apps/platform/app/Domain/Communication/Actions/ScheduleCommunicationCampaign.php",
  );
  assert.match(migration, /consent_basis/);
  assert.match(migration, /quiet_hours_start/);
  assert.match(migration, /destination_hash/);
  assert.match(migration, /provider_message_id_hash/);
  assert.doesNotMatch(migration, /recipient_email|recipient_phone|destination_encrypted/);
  assert.match(campaign, /Maker-checker control requires a different communication approver/);
  assert.match(campaign, /hash_only_until_channel_delivery/);
  assert.match(campaign, /content_checksum/);
});

test("Phase 6 routes, OpenAPI and typed web and Flutter clients stay aligned", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/lms-communications-client.ts",
  );
  const dart = await text(
    "apps/mobile/lib/api/generated/lms_communications_api.dart",
  );
  for (const operation of [
    "createLmsCourse",
    "publishLmsCourse",
    "enrollLmsStudent",
    "submitLmsAssignment",
    "gradeLmsSubmission",
    "submitLmsQuizAttempt",
    "scheduleLiveClass",
    "recordLiveAttendanceEvent",
    "createCommunicationCampaign",
    "decideCommunicationCampaign",
  ]) {
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(routes, /lms\/courses\/\{course\}\/publication/);
  assert.match(routes, /live-classes\/sessions\/\{session\}\/attendance-events/);
  assert.match(routes, /communications\/campaigns\/\{campaign\}\/decision/);
  assert.match(typescript, /Scores must be safe integer basis points from 0 through 10000/);
  assert.match(dart, /Scores must be integer basis points from 0 through 10000/);
});

test("LMS reconciliation is deterministic and blocks unsafe learning or delivery evidence", async () => {
  const fixture = JSON.parse(
    await text(
      "tools/data-reconciliation/fixtures/smart-school-lms-communications-sanitized-sample.json",
    ),
  );
  const first = reconcileLmsCommunicationsExport(fixture);
  const second = reconcileLmsCommunicationsExport(fixture);
  assert.equal(first.source_fingerprint, second.source_fingerprint);
  assert.equal(first.contains_direct_identifiers, false);
  assert.equal(first.summary.ready_for_import, false);
  assert.ok(first.review_items.some((item) => item.issue_type === "orphan_learning_reference"));
  assert.ok(first.review_items.some((item) => item.issue_type === "duplicate_learning_event_identity"));
  assert.ok(first.review_items.some((item) => item.issue_type === "invalid_learning_score"));
});

test("interactive Learning Operations and Delivery Center expose honest Phase 6 boundaries", async () => {
  const shell = await text("app/platform-shell.tsx");
  const workspace = await text("app/lms-communications-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  const deliveryWorkspace = await text("app/delivery-workspace.tsx");
  const acceptance = await text("docs/PHASE_6_ACCEPTANCE.md");
  const mapping = await text("docs/migration/PHASE_6_LMS_COMMUNICATIONS_MAP.md");

  assert.match(shell, /<LmsCommunicationsWorkspace/);
  assert.match(workspace, /Versioned course studio/);
  assert.match(workspace, /Assessment & grading queue/);
  assert.match(workspace, /Course gradebook/);
  assert.match(workspace, /Live provider control/);
  assert.match(workspace, /Consent-aware communication/);
  assert.match(deliveryWorkspace, /PHASE 6 LMS, LIVE CLASS & COMMUNICATION SLICE/);
  assert.match(delivery, /title: "LMS, live classes & communication"[\s\S]*status: "In progress"/);
  assert.match(acceptance, /source controls and the canonical shared-session[\s\S]*workspace are runtime-verified/i);
  assert.match(acceptance, /provider, approved-data and authenticated[\s\S]*role\/browser acceptance remain pending/i);
  assert.match(acceptance, /Production posture remains \*\*NO-GO\*\*/i);
  assert.match(mapping, /online_courses/);
  assert.match(mapping, /communication_deliveries/);
});
