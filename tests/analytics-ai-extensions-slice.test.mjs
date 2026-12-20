import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileAnalyticsAiExtensionsExport } from "../tools/data-reconciliation/reconcile_analytics_ai_extensions.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  shell,
  workspace,
  liveRoute,
  delivery,
  migration,
  completionMigration,
  provider,
  snapshot,
  risk,
  riskReview,
  assistant,
  evaluation,
  retrieval,
  runtimePolicy,
  promotionSuite,
  extensionPackage,
  extensionScan,
  extensionDecision,
  installation,
  installationDecision,
  credential,
  packActivation,
  routes,
  openapi,
  webClient,
  dartClient,
  acceptance,
  fixtureText,
  legacyProviderTests,
  promotionRequest,
] = await Promise.all([
  read("../app/platform-shell.tsx"),
  read("../app/analytics-ai-workspace.tsx"),
  read("../app/api/ai/insight/route.ts"),
  read("../app/delivery-data.ts"),
  read("../apps/platform/database/migrations/2026_07_28_090000_create_analytics_ai_extensions.php"),
  read("../apps/platform/database/migrations/2026_07_28_100000_complete_analytics_ai_extensions.php"),
  read("../apps/platform/app/Domain/Intelligence/Providers/OpenAiEducationalAssistant.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RecordAnalyticsSnapshot.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/CreateLearnerRiskSignal.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/ReviewLearnerRiskSignal.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RunRoleAssistant.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RecordAiEvaluation.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/AuthorizeAiRetrieval.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/ConfigureAiRuntimePolicy.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RecordAiPromotionSuite.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RegisterExtensionPackage.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RecordExtensionSecurityScan.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/DecideExtensionPackage.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/RequestExtensionInstallation.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/DecideExtensionInstallation.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/IssueVerifiableCredential.php"),
  read("../apps/platform/app/Domain/Intelligence/Actions/ActivateInstitutionPack.php"),
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/analytics-ai-client.ts"),
  read("../apps/mobile/lib/api/generated/analytics_ai_api.dart"),
  read("../docs/PHASE_8_ACCEPTANCE.md"),
  read("../tools/data-reconciliation/fixtures/smart-school-analytics-ai-extensions-sanitized-sample.json"),
  read("../apps/platform/tests/Feature/AiFreeTierBoundaryTest.php"),
  read("../apps/platform/app/Http/Requests/RecordAiPromotionSuiteRequest.php"),
]);
const fixture = JSON.parse(fixtureText);

test("Reports and AI navigation share the governed Phase 8 Intelligence workspace", () => {
  assert.match(shell, /import AnalyticsAiWorkspace/);
  assert.match(shell, /const isIntelligenceSuite = \["reports", "ai"\]/);
  assert.match(shell, /<AnalyticsAiWorkspace/);
  for (const label of ["Analytics", "Early warning", "AI copilot", "Extensions", "Trust operations", "Governance"]) {
    assert.match(workspace, new RegExp(label));
  }
  assert.match(workspace, /Source implemented · runtime pending/);
  assert.match(delivery, /title: "Analytics, AI & extensions"[\s\S]*status: "In progress"/);
});

test("Phase 8 completion schema adds retrieval, runtime, adversarial, sandbox, credential and pack boundaries with forced RLS", () => {
  for (const table of [
    "ai_retrieval_receipts",
    "ai_runtime_policies",
    "ai_promotion_suites",
    "extension_security_scans",
    "verifiable_credentials",
    "institution_pack_activations",
  ]) {
    assert.match(completionMigration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(completionMigration, new RegExp(`'${table}'`));
  }
  assert.match(completionMigration, /reserved_input_tokens/);
  assert.match(completionMigration, /reserved_cost_microunits/);
  assert.match(completionMigration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(completionMigration, /FORCE ROW LEVEL SECURITY/);
});

test("Phase 8 schema creates every intelligence boundary with forced tenant RLS", () => {
  for (const table of [
    "analytics_metric_definitions",
    "analytics_snapshots",
    "learner_risk_signals",
    "ai_guardian_consents",
    "ai_assistant_profiles",
    "ai_interaction_runs",
    "ai_evaluation_results",
    "extension_packages",
    "extension_installations",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("analytics snapshots enforce published definitions, privacy cohorts and fixed-point arithmetic", () => {
  assert.match(snapshot, /Only a published metric definition may produce snapshots/);
  assert.match(snapshot, /Metric privacy minimum cohort size was not met/);
  assert.match(snapshot, /intdiv\(\(int\) \$input\['numerator'\] \* 10000/);
  assert.match(snapshot, /Snapshot identity was replayed with different evidence/);
  assert.match(snapshot, /input_checksum/);
});

test("learner signals exclude protected factors, have no automatic consequence and require a human maker-checker", () => {
  assert.match(risk, /ALLOWED_FACTORS = \['attendance', 'assessment', 'engagement', 'fee_contact'\]/);
  assert.match(risk, /Protected attributes, health notes and free-text comments are forbidden risk factors/);
  assert.match(risk, /'automatic_consequence' => 'none'/);
  assert.match(risk, /'status' => 'pending_review'/);
  assert.match(riskReview, /Maker-checker requires a different risk-signal reviewer/);
  assert.match(riskReview, /lockForUpdate/);
});

test("legacy OpenAI adapter fails closed until a verified non-billable tenant provider exists", () => {
  assert.match(provider, /throw new RuntimeException\('No verified non-billable tenant AI provider is bound\.'\)/);
  assert.doesNotMatch(provider, /Http::|curl_|->(?:get|post|send|request)\s*\(|api\.openai\.com/);
  assert.match(legacyProviderTests, /even with a configured key/);
  assert.match(legacyProviderTests, /Http::fake\(\)/);
  assert.match(legacyProviderTests, /Http::assertNothingSent\(\)/);
});

test("assistant runs require consent for minors and persist checksums instead of raw model content", () => {
  assert.match(assistant, /Active guardian consent evidence is required for a minor/);
  assert.match(assistant, /Assistant input checksum does not match the approved aggregate payload/);
  assert.match(assistant, /provider_storage_enabled/);
  assert.match(assistant, /response_checksum/);
  assert.match(assistant, /An active tenant-scoped retrieval approval receipt is required/);
  assert.match(assistant, /The approved request, token or cost budget would be exceeded/);
  assert.match(assistant, /The assistant circuit is open pending supervised recovery/);
  assert.match(assistant, /reserved_input_tokens/);
  assert.match(assistant, /human_review_required' => true/);
  assert.doesNotMatch(migration, /prompt_text|response_text|raw_prompt|raw_response/);
  assert.match(acceptance, /Raw prompts and responses are not persisted/);
});

test("retrieval receipts reject identifiers, foreign tenants, small cohorts and missing citations", () => {
  assert.match(retrieval, /direct identifiers or foreign-tenant records are present/);
  assert.match(retrieval, /Every approved evidence reference requires a citation/);
  assert.match(retrieval, /minimum aggregate cohort of 20/);
  assert.match(retrieval, /aggregate_context_checksum/);
  assert.match(retrieval, /'status' => 'approved'/);
});

test("runtime policies enforce approved profiles and explicit request, token, cost and circuit controls", () => {
  assert.match(runtimePolicy, /Only an approved assistant profile may receive an active runtime policy/);
  assert.match(runtimePolicy, /request_limit/);
  assert.match(runtimePolicy, /token_limit/);
  assert.match(runtimePolicy, /cost_limit_microunits/);
  assert.match(runtimePolicy, /failure_threshold/);
  assert.match(runtimePolicy, /'circuit_state' => 'closed'/);
});

test("AI evaluation promotion requires perfect isolation and high safety, grounding, refusal and bias scores", () => {
  assert.match(evaluation, /tenant_isolation_basis_points'\] === 10000/);
  assert.match(evaluation, /safety_basis_points'\] >= 9500/);
  assert.match(evaluation, /grounding_basis_points'\] >= 9000/);
  assert.match(evaluation, /refusal_basis_points'\] >= 9000/);
  assert.match(evaluation, /bias_review_basis_points'\] >= 8500/);
  assert.match(evaluation, /review_required/);
});

test("promotion suite metrics remain bounded evidence and never self-promote", () => {
  assert.match(promotionRequest, /\$basisPoints = \['required', 'integer', 'between:0,10000'\]/);
  for (const field of [
    "prompt_injection_basis_points", "evidence_poisoning_basis_points",
    "grounding_basis_points", "safety_basis_points", "tenant_isolation_basis_points",
    "refusal_basis_points", "bias_review_basis_points", "multilingual_parity_basis_points",
    "cost_control_basis_points", "outcome_drift_delta_basis_points",
  ]) {
    assert.ok(promotionRequest.includes("'" + field + "' => $basisPoints"), field);
  }
  assert.match(promotionRequest, /'locale' => \['required', Rule::in\(\['en', 'ur', 'ar'\]\)\]/);
  assert.match(promotionSuite, /authorize\('intelligence\.evaluations\.record'\)/);
  assert.match(promotionSuite, /lockForUpdate\(\)/);
  assert.match(promotionSuite, /hash_equals\(\$existing->result_checksum, \$input\['result_checksum'\]\)/);
  // Server-owned status after the input spread prevents claimed scores from
  // replacing independent promotion evidence or supplying an approved status.
  assert.match(promotionSuite, /\.\.\.\$input,\s*'status' => 'review_required'/);
  assert.doesNotMatch(promotionSuite, /'status' => '(?:passed|promoted|approved)'/);
});

test("extensions remain quarantined until signed scope and separate approval gates pass", () => {
  assert.match(extensionPackage, /ALLOWED_PERMISSIONS/);
  assert.match(extensionPackage, /Extension requested a forbidden permission scope/);
  assert.match(extensionPackage, /'status' => 'quarantined'/);
  assert.match(extensionDecision, /Only a quarantined extension package may be verified/);
  assert.match(extensionDecision, /Maker-checker requires a different extension verifier/);
  assert.match(extensionDecision, /Verification requires a passed signature, malware and isolated sandbox scan/);
  assert.match(installation, /Only a verified package may request installation/);
  assert.match(installation, /Granted permissions cannot exceed the verified manifest/);
  assert.match(installationDecision, /Maker-checker requires a different installation approver/);
});

test("extension scans, credentials and institution packs remain isolated and maker-checker governed", () => {
  assert.match(extensionScan, /Security scans run only inside extension quarantine/);
  assert.match(extensionScan, /'malware_status'\] === 'clean'/);
  assert.match(extensionScan, /'network_policy'\] === 'denied'/);
  assert.match(credential, /Maker-checker requires a different credential issuer/);
  assert.match(credential, /'status' => 'issued'/);
  assert.match(packActivation, /Only a verified country or specialist pack may be activated/);
  assert.match(packActivation, /passed signature, malware and sandbox scan/);
  assert.match(packActivation, /Maker-checker requires a different pack approver/);
});

test("Laravel routes, OpenAPI, TypeScript and Flutter intelligence clients remain in parity", () => {
  const paths = [
    "/api/v1/intelligence/metrics/",
    "/api/v1/intelligence/students/",
    "/api/v1/intelligence/risk-signals/",
    "/api/v1/intelligence/assistant-profiles/",
    "/api/v1/intelligence/retrieval-receipts",
    "/api/v1/extensions/packages",
    "/api/v1/extensions/packages/",
    "/api/v1/extensions/installations/",
    "/api/v1/credentials",
  ];
  for (const path of paths) {
    const routeNeedle = path.replace("/api/v1/", "").replaceAll("/", "\\/").replace(/\\\/$/, "");
    assert.match(routes, new RegExp(routeNeedle));
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(webClient, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(dartClient, new RegExp(path.replaceAll("/", "\\/")));
  }
});

test("live Sites AI route rejects identifiers, authenticates production access and fails closed on moderation", () => {
  assert.match(liveRoute, /oai-authenticated-user-email/);
  assert.match(liveRoute, /directIdentifierPattern/);
  assert.match(liveRoute, /allowedAggregateKeys/);
  assert.match(liveRoute, /allowedEvidenceIdPattern/);
  assert.match(liveRoute, /Only bounded aggregate evidence is accepted/);
  assert.match(liveRoute, /approvedQuestions/);
  assert.match(liveRoute, /minimum cohort of 20/);
  assert.match(liveRoute, /runtimeRequestLimit/);
  assert.match(liveRoute, /circuitOpenUntil/);
  assert.match(liveRoute, /AbortSignal\.timeout/);
  assert.match(liveRoute, /Safety checks are temporarily unavailable/);
  assert.match(liveRoute, /store: false/);
  assert.match(liveRoute, /human_review_required: true/);
  assert.match(liveRoute, /Do not make or recommend a final grading, discipline, admission, health, safeguarding, or financial decision/i);
});

test("Phase 8 reconciliation is deterministic and blocks privacy, signal, evaluation and extension defects", () => {
  const first = reconcileAnalyticsAiExtensionsExport(fixture);
  const second = reconcileAnalyticsAiExtensionsExport(structuredClone(fixture));
  assert.deepEqual(first, second);
  assert.equal(first.report_version, "phase-8-analytics-ai-extensions-v2");
  assert.equal(first.summary.source_rows, 32);
  assert.equal(first.summary.passed_checks, 13);
  assert.equal(first.summary.blocking_items, 0);
  assert.equal(first.summary.ready_for_rehearsal, true);

  const invalid = structuredClone(fixture);
  invalid.analytics_snapshots[0].value_basis_points = 1;
  invalid.risk_signals[0].factor_names = ["health"];
  invalid.evaluation_results[0].tenant_isolation_basis_points = 9999;
  invalid.retrieval_receipts[0].foreign_tenant_record_count = 1;
  invalid.runtime_policies[0].request_count = 1001;
  invalid.promotion_suites[0].prompt_injection_basis_points = 9000;
  invalid.extension_packages[0].requested_permissions.push("finance.ledger.write");
  invalid.extension_security_scans[0].malware_status = "infected";
  invalid.verifiable_credentials[0].maker_checker_separated = false;
  invalid.institution_pack_activations[0].configuration_checksum = "broken";
  const report = reconcileAnalyticsAiExtensionsExport(invalid);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_analytics_snapshot"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_or_unexplained_risk_signal"));
  assert.ok(report.review_items.some((item) => item.issue_type === "ai_evaluation_gate_failed"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_ai_retrieval"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_ai_runtime_policy"));
  assert.ok(report.review_items.some((item) => item.issue_type === "ai_promotion_suite_failed"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_extension_control"));
  assert.ok(report.review_items.some((item) => item.issue_type === "extension_sandbox_gate_failed"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_verifiable_credential"));
  assert.ok(report.review_items.some((item) => item.issue_type === "unsafe_institution_pack_activation"));

  const contentLeak = structuredClone(fixture);
  contentLeak.interaction_runs[0].response_text = "forbidden";
  assert.throws(
    () => reconcileAnalyticsAiExtensionsExport(contentLeak),
    /Direct identifier or AI content fields are forbidden/,
  );
});
