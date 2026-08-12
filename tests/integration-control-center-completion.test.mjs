import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileIntegrationCenter } from "../tools/data-reconciliation/reconcile_integration_center.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  operations,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  shell,
  styles,
  acceptance,
  migrationMap,
  phaseStatus,
  delivery,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_040000_create_integration_control_center.php"),
  read("apps/platform/app/Domain/Integrations/GovernedIntegrationOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/IntegrationCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/integration-center-client.ts"),
  read("apps/mobile/lib/api/generated/integration_center_api.dart"),
  read("app/integration-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/INTEGRATION_CONTROL_CENTER_ACCEPTANCE.md"),
  read("docs/migration/INTEGRATION_CONTROL_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/integration-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Integration Center migration creates nine forced-RLS evidence tables without direct credentials", () => {
  for (const table of [
    "tenant_integration_profiles",
    "tenant_integration_secret_references",
    "tenant_integration_service_accounts",
    "tenant_integration_webhook_events",
    "tenant_integration_delivery_attempts",
    "tenant_integration_health_checks",
    "tenant_integration_rate_limit_windows",
    "tenant_integration_reconciliations",
    "tenant_integration_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:password|secret|api_key|access_token|refresh_token|email|phone|payload|response_body)'/);
});

test("profile, credential and service-account governance is versioned and fail closed", () => {
  assert.match(operations, /Integration profile versions must advance monotonically without gaps/);
  assert.match(operations, /Profile activation requires exact pending evidence and a different authorized approver/);
  assert.match(operations, /Secret rotation request and approval require different actors/);
  assert.match(operations, /Secret-reference versions must advance monotonically without gaps/);
  assert.match(operations, /Service accounts require a separate approver and expire within 90 days/);
  assert.match(controller, /vault\|kms\|secretsmanager\|keyvault\|doppler/);
  assert.match(provider, /platform\.integrations\.secrets\.rotate/);
});

test("webhook, delivery, rate-limit and health operations preserve trust and replay boundaries", () => {
  assert.match(operations, /Webhook replay has conflicting payload evidence/);
  assert.match(operations, /Webhook release requires trusted exact evidence, actor separation and a bounded replay count/);
  assert.match(operations, /Delivery attempts must advance monotonically, remain retry-bounded and carry retry time/);
  assert.match(operations, /Server-owned integration rate limit is exhausted for this window/);
  assert.match(operations, /Provider health evidence must expire within 15 minutes/);
  assert.match(provider, /integration_worker/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose ten Integration Center operations", () => {
  const paths = [
    "/api/v1/platform/integrations/catalog",
    "/api/v1/platform/integrations/profiles",
    "/api/v1/platform/integrations/profiles/{profile}/approval",
    "/api/v1/platform/integrations/profiles/{profile}/secret-rotations",
    "/api/v1/platform/integrations/service-accounts",
    "/api/v1/platform/integrations/webhook-events",
    "/api/v1/platform/integrations/webhook-events/{event}/release",
    "/api/v1/platform/integrations/delivery-attempts",
    "/api/v1/platform/integrations/health-checks",
    "/api/v1/platform/integrations/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replace("{profile}", "${profileId}").replace("{event}", "${eventId}");
    const dartPath = path.replace("{profile}", "$profileId").replace("{event}", "$eventId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/integrations'\)/);
  assert.match(routes, /whereUuid\('profile'\)/);
  assert.match(routes, /whereUuid\('event'\)/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Integration Center covers catalog, secrets, webhooks, delivery, access and reconciliation", () => {
  for (const label of [
    "One governed boundary for every external provider",
    "Record separate profile approval",
    "Rotate reference",
    "Verify & release selected event",
    "Run approved retry",
    "Issue bounded service account",
    "Run 17-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /IntegrationCenterWorkspace/);
  assert.match(shell, /integration-center/);
  assert.match(styles, /\.integration-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 42 rows and 17 controls without claiming production", () => {
  const report = reconcileIntegrationCenter(fixture);
  assert.equal(report.report_version, "integration-control-center-v1");
  assert.equal(report.summary.evidence_rows, 42);
  assert.equal(report.summary.checks, 17);
  assert.equal(report.summary.passed_checks, 17);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /42 evidence rows/);
  assert.match(acceptance, /17\/17/);
});

test("reconciliation rejects secrets, foreign tenants, self approval, untrusted events and control drift", () => {
  const forged = structuredClone(fixture);
  forged.metadata.api_key = "forbidden";
  forged.profiles[0].tenant_id = "33000000-0000-7000-8000-000000000999";
  forged.profiles[1].approved_by_hash = forged.profiles[1].requested_by_hash;
  forged.secret_references[0].secret_reference = "raw-value";
  forged.service_accounts[0].expires_at = "2027-07-01T00:00:00Z";
  forged.webhook_events[4].status = "released";
  forged.delivery_attempts[1].attempt_number = 3;
  forged.health_checks[0].expires_at = "2026-07-30T11:00:00Z";
  forged.rate_limit_windows[0].consumed_count = 121;
  forged.audit_receipts[0].aggregate_id = "33000000-0000-7000-8000-000000009999";
  forged.reconciliations[0].webhook_event_count = 7;

  const report = reconcileIntegrationCenter(forged);
  const issues = report.review_items.map((item) => item.issue_type);
  for (const issue of [
    "direct_identifier_or_secret",
    "cross_tenant_integration_row",
    "profile_self_approval",
    "raw_or_invalid_secret_reference",
    "invalid_service_account",
    "invalid_webhook_trust_transition",
    "delivery_attempt_gap",
    "invalid_health_evidence",
    "invalid_rate_limit_window",
    "orphan_audit_receipt",
    "reconciliation_control_drift",
  ]) assert.ok(issues.includes(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("acceptance evidence preserves real provider, runtime, data and UAT gates", async () => {
  await access(new URL("docs/migration/phase-integration-control-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as live provider connectivity/);
  assert.match(migrationMap, /Do not migrate raw passwords/);
  assert.match(migrationMap, /ready_for_production: false/);
  assert.match(phaseStatus, /Integration Control Center/);
  assert.match(delivery, /Integration, API & Webhook Control Center/);
});
