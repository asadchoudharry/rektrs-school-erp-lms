import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("LMS and communications expose six role-scoped read routes", async () => {
  const routes = await read("apps/platform/routes/api.php");
  for (const [path, action] of [
    ["lms/overview", "overview"],
    ["lms/courses", "courses"],
    ["lms/assessments", "assessments"],
    ["lms/gradebook", "gradebook"],
    ["live-classes/sessions", "liveClasses"],
    ["communications/campaigns", "communications"],
  ]) {
    assert.match(routes, new RegExp(`Route::get\\('${path}'.*${action}`, "s"));
  }
});

test("learning reads lock tenant context and student guardian teacher scopes", async () => {
  const controller = await read("apps/platform/app/Http/Controllers/Api/V1/Learning/LmsCommunicationsQueryController.php");
  for (const permission of [
    "lms.overview.read", "lms.courses.read", "lms.assessments.read", "lms.gradebook.read",
    "live_classes.sessions.read", "communications.campaigns.read", "sis.portal.self",
  ]) assert.match(controller, new RegExp(permission.replaceAll(".", "\\.")));
  assert.match(controller, /TenantContext::class/);
  assert.match(controller, /SisPortalIdentity::query\(\)/);
  assert.match(controller, /where\('user_id', \$request->user\(\)->getKey\(\)\)/);
  assert.match(controller, /student_guardians as links/);
  assert.match(controller, /whereIn\('scoped_enrollments\.student_id', \$scope\['student_ids'\]\)/);
  assert.match(controller, /subject_offerings.*teacher_user_id/s);
  assert.match(controller, /recipient_type.*guardian/s);
});

test("learning read responses preserve minimum disclosure", async () => {
  const controller = await read("apps/platform/app/Http/Controllers/Api/V1/Learning/LmsCommunicationsQueryController.php");
  assert.match(controller, /artifact_checksum/);
  assert.match(controller, /delivery_summary/);
  assert.doesNotMatch(controller, /content_reference|artifact_reference|provider_meeting_id_hash|participant_reference_hash|destination_hash|provider_message_id_hash|secret_reference/);
  assert.doesNotMatch(controller, /email_ciphertext|phone_ciphertext/);
});

test("permissions OpenAPI and web and Flutter clients align on connected learning reads", async () => {
  const [provider, openapi, typescript, dart] = await Promise.all([
    read("apps/platform/app/Providers/AppServiceProvider.php"),
    read("packages/api-contracts/openapi.yaml"),
    read("packages/api-contracts/generated/typescript/lms-communications-client.ts"),
    read("apps/mobile/lib/api/generated/lms_communications_api.dart"),
  ]);
  for (const permission of ["lms.overview.read", "lms.courses.read", "lms.assessments.read", "lms.gradebook.read", "live_classes.sessions.read", "communications.campaigns.read"]) {
    assert.match(provider, new RegExp(permission.replaceAll(".", "\\.")));
  }
  for (const operation of ["getLearningOverview", "listLearningCourses", "getLearningAssessments", "getLearningGradebook", "getLiveClasses", "getCommunicationCampaigns"]) {
    assert.ok(openapi.includes(`operationId: ${operation}`));
  }
  for (const method of ["getLearningOverview", "getLearningCourses", "getLearningAssessments", "getLearningGradebook", "getLiveClasses", "getCommunicationCampaigns"]) {
    assert.match(typescript, new RegExp(`${method}\\(`));
    assert.match(dart, new RegExp(`${method}\\(`));
  }
  assert.match(typescript, /method: "GET" \| "POST" \| "PUT"/);
  assert.match(dart, /_request\('GET'/);
});

test("connected learning UI uses memory-only authentication and fails closed by role", async () => {
  const [runtime, workspace] = await Promise.all([
    read("app/lms-communications-runtime.ts"),
    read("app/lms-communications-workspace.tsx"),
  ]);
  assert.match(runtime, /connectLearningRuntime/);
  assert.match(runtime, /school-erp-web-lms-communications/);
  assert.doesNotMatch(runtime, /localStorage|sessionStorage|indexedDB/i);
  assert.match(workspace, /Promise\.allSettled/);
  for (const method of ["getLearningOverview", "getLearningCourses", "getLearningAssessments", "getLearningGradebook", "getLiveClasses", "getCommunicationCampaigns"]) {
    assert.match(workspace, new RegExp(`client\\.${method}`));
  }
  assert.match(workspace, /publishLmsCourse/);
  assert.match(workspace, /gradeLmsSubmission/);
  assert.match(workspace, /decideCommunicationCampaign/);
  assert.match(workspace, /No rehearsal records were substituted/);
  assert.match(workspace, /Visible records are rehearsal data until Laravel is connected/);
  assert.match(workspace, /PostgreSQL\/Valkey\/provider acceptance stays external/);
});

test("template admin and Sendqon sandbox use tenant-scoped governed operations", async () => {
  const [controller, credentialAction, action, client, workspace, openapi] = await Promise.all([
    read("apps/platform/app/Http/Controllers/Api/V1/Communication/CommunicationAdminController.php"),
    read("apps/platform/app/Domain/Finance/Actions/ProvisionMerchantCredentials.php"),
    read("apps/platform/app/Domain/Communication/Actions/ManageCommunicationMessageTemplates.php"),
    read("packages/api-contracts/generated/typescript/lms-communications-client.ts"),
    read("app/school-lms-communications-workspace.tsx"),
    read("packages/api-contracts/openapi.yaml"),
  ]);
  assert.match(controller, /Gate::any/);
  assert.match(controller, /where\('gateway_memberships.tenant_id', \$context->tenantId\(\)\)/);
  assert.match(controller, /whereJsonLength\('gateway_memberships.permissions', 1\)/);
  assert.match(credentialAction, /where\('tenant_id', \$context->tenantId\(\)\)/);
  assert.match(action, /different authorized checker/);
  assert.ok(workspace.includes("template.can_edit"));
  assert.ok(workspace.includes("template.can_publish"));
  assert.ok(controller.includes("'can_edit'"));
  assert.ok(controller.includes("'can_publish'"));
  for (const method of ["getCommunicationTemplates", "createCommunicationTemplate", "updateCommunicationTemplate", "publishCommunicationTemplate", "getSendqonSandboxProfile", "provisionSendqonSandbox"]) {
    assert.ok(client.includes(method + "("));
    assert.ok(workspace.includes(method), method);
    assert.ok(openapi.includes("operationId: " + method));
  }
});

test("Sendqon provisioning and receipt verification share the reference-bound credential vault", async () => {
  const [controller, issuer, provision, profile, callback, verifier] = await Promise.all([
    read("apps/platform/app/Http/Controllers/Api/V1/Communication/CommunicationAdminController.php"),
    read("apps/platform/app/Domain/Finance/Actions/IssueGatewayCredentialToken.php"),
    read("apps/platform/app/Domain/Finance/Actions/ProvisionMerchantCredentials.php"),
    read("apps/platform/app/Domain/Finance/Models/PaymentGatewayProfile.php"),
    read("apps/platform/app/Http/Controllers/Api/V1/Communication/SendqonDeliveryCallbackController.php"),
    read("apps/platform/app/Domain/Communication/Support/ProfileBoundSendqonReceiptVerifier.php"),
  ]);
  assert.match(controller, /DB::transaction\(function \(\) use \([^)]*\$issue, \$provision\)[\s\S]*\$issued = \$issue->handle\([\s\S]*return \$provision->handle\([\s\S]*\$issued\['token'\],[\s\S]*\$input\['service_actor_id'\],[\s\S]*\}, attempts: 3\)/);
  assert.match(issuer, /where\('tenant_id', \$tenantId\)/);
  assert.match(issuer, /whereNull\('campus_id'\)->orWhere\('campus_id', \$context->campusId\(\)\)/);
  assert.match(provision, /'encrypted_credentials' => null/);
  assert.match(provision, /'status' => 'revoked'/);
  assert.match(profile, /Str::isUuid\(\$reference\)[\s\S]*GatewayCredentialVault::class\)->resolve\(\$this\)/);
  assert.match(callback, /decryptedCredentials\(\) !== null/);
  assert.match(verifier, /\$profile->decryptedCredentials\(\)/);
  assert.doesNotMatch(verifier, /getAttribute\('encrypted_credentials'\)/);
});
