import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [workspace, runtime, shell, layout, styles, provider, providers, controller, client] = await Promise.all([
  read("app/school-lms-communications-workspace.tsx"),
  read("app/school-lms-communications-runtime.ts"),
  read("app/school-app-shell.tsx"),
  read("app/layout.tsx"),
  read("app/school-lms-communications-workspace.css"),
  read("apps/platform/app/Providers/LmsWorkspaceRouteServiceProvider.php"),
  read("apps/platform/bootstrap/providers.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Learning/LmsWorkspaceContextController.php"),
  read("packages/api-contracts/generated/typescript/lms-communications-client.ts"),
]);

test("canonical LMS and communications routes reuse the one School session", () => {
  assert.match(shell, /import SchoolLmsCommunicationsWorkspace/);
  assert.match(shell, /route\.id === "lms" \|\| route\.id === "communications"/);
  assert.match(shell, /dedicatedSis \|\| dedicatedAcademic \|\| dedicatedAdmissionsFinance \|\| dedicatedLearning/);
  assert.match(shell, /<SchoolLmsCommunicationsWorkspace session=\{session\} routeId=\{route\.id\} \/>/);
  assert.match(workspace, /session\.clients\.learning/);
  assert.match(workspace, /session\.clients\.sis/);
  assert.doesNotMatch(workspace + runtime, /connectLearningRuntime|LearningRuntimeCredentials|school-erp-web-lms-communications|\/api\/v1\/auth\/tokens/);
  assert.doesNotMatch(workspace + runtime, /localStorage|sessionStorage|indexedDB/i);
  assert.doesNotMatch(workspace, />Tenant UUID<|>Institution UUID<|>Campus UUID<|>Academic Session UUID<|>Provider Profile UUID</i);
});

test("LMS workspace context is tenant middleware protected and minimum disclosure", () => {
  assert.match(provider, /api\/v1\/lms/);
  assert.match(provider, /auth:sanctum/);
  assert.match(provider, /tenant\.context/);
  assert.match(provider, /tenant\.access/);
  assert.match(provider, /workspace-context/);
  assert.match(providers, /LmsWorkspaceRouteServiceProvider::class/);
  assert.match(runtime, /\/api\/v1\/lms\/workspace-context/);
  assert.match(runtime, /X-Academic-Session-ID/);
  for (const field of ["provider_profiles", "certificate_templates", "lti_tools", "interoperability_review", "moderation_queue"]) {
    assert.match(controller, new RegExp(field));
  }
  assert.match(controller, /where\('profiles\.status', 'enabled'\)/);
  assert.match(controller, /whereNotNull\('tools\.verified_at'\)/);
  assert.doesNotMatch(controller, /secret_reference|client_id|issuer|oidc_auth_url|jwks_url|token_url|storage_path|manifest_checksum|author_id/);
  assert.doesNotMatch(controller, /SECURITY DEFINER|BYPASSRLS|DISABLE ROW LEVEL SECURITY/i);
});

test("connected course and assessment desk uses live APIs and safe human pickers", () => {
  for (const method of ["getLearningOverview", "getLearningCourses", "getLearningAssessments", "getLearningGradebook", "createLmsCourse", "publishLmsCourse", "enrollLmsStudent", "gradeLmsSubmission"]) {
    assert.match(workspace, new RegExp(method));
    assert.match(client, new RegExp(method));
  }
  assert.match(workspace, /session\.clients\.sis\.listStudents/);
  assert.match(workspace, /enrollment_key: schoolLearningIdempotencyKey/);
  assert.match(workspace, /grading_version: submission\.grading_version \+ 1/);
  assert.match(workspace, /strictPercentToBasisPoints/);
  assert.match(workspace, /object-storage \/ quiz-engine boundary/);
  assert.doesNotMatch(workspace, /courseSeed|submissionSeed|rehearsal data|sample learner|Connecting runtime/i);
});

test("live classes use enabled non-secret provider references and never manual technical IDs", () => {
  assert.match(workspace, /provider_profiles/);
  assert.match(workspace, /scheduleLiveClass/);
  assert.match(workspace, /live_provider_profile_id: provider\.id/);
  assert.match(workspace, /provider: provider\.provider/);
  assert.match(workspace, /No enabled provider profile/);
  assert.doesNotMatch(workspace, /secret_reference|provider_meeting_id_hash|participant_reference_hash/);
});

test("communications preserve consent approval and hashed evidence without raw destinations", () => {
  for (const method of ["getCommunicationCampaigns", "createCommunicationCampaign", "decideCommunicationCampaign"]) {
    assert.match(workspace, new RegExp(method));
    assert.match(client, new RegExp(method));
  }
  assert.match(workspace, /sha256Hex/);
  assert.match(workspace, /consent_basis/);
  assert.match(workspace, /quiet_hours_start/);
  assert.match(workspace, /audience_filters: \{\}/);
  assert.match(workspace, /raw destinations, meeting identifiers and unrelated learners never enter this browser workspace/i);
  assert.doesNotMatch(workspace + runtime, /destination_hash|provider_message_id_hash|email_ciphertext|phone_ciphertext/);
});

test("extensions expose governed review and certificate actions but not low-level security forms", () => {
  for (const method of ["decideLmsInteroperabilityPackage", "moderateLearningDiscussionPost", "issueLearningCertificate"]) {
    assert.match(workspace, new RegExp(method));
    assert.match(client, new RegExp(method));
  }
  assert.match(workspace, /published gradebook evidence/i);
  assert.match(workspace, /LTI \+ XAPI/);
  assert.match(workspace, /not exposed as manual forms/i);
  for (const permission of ["lms.interoperability.import", "lms.interoperability.approve", "lms.xapi.ingest", "lms.lti.launch", "lms.discussions.moderate", "lms.certificates.issue", "lms.realtime.publish"]) {
    assert.match(controller, new RegExp(permission.replaceAll(".", "\\.")));
  }
});

test("shared learning runtime enforces exact score transport and browser-memory hashing", () => {
  assert.match(runtime, /strictPercentToBasisPoints/);
  assert.match(runtime, /Percentage cannot exceed 100/);
  assert.match(runtime, /crypto\.subtle\.digest\("SHA-256"/);
  assert.match(runtime, /crypto\.randomUUID\(\)/);
});

test("learning workspace styling is globally loaded responsive and reduced-motion safe", () => {
  assert.match(layout, /school-lms-communications-workspace\.css/);
  assert.match(styles, /school-learning-workspace/);
  assert.match(styles, /@media\(max-width:760px\)/);
  assert.match(styles, /prefers-reduced-motion/);
});
