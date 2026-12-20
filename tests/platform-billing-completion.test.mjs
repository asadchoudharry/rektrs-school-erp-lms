import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcilePlatformBilling } from "../tools/data-reconciliation/reconcile_platform_billing.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  prorationMigration,
  prorationCalculator,
  prorationTests,
  stagePlan,
  approvePlan,
  requestChange,
  approveChange,
  issueInvoice,
  gatewayEvent,
  reconciliationAction,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  delivery,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_29_040000_complete_platform_subscription_billing.php"),
  read("apps/platform/database/migrations/2026_12_11_040000_add_subscription_proration_period_evidence.php"),
  read("apps/platform/app/Domain/PlatformBilling/Support/SubscriptionProrationCalculator.php"),
  read("apps/platform/tests/Feature/PlatformSubscriptionProrationTest.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/StagePlanVersion.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/ApprovePlanVersion.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/RequestSubscriptionChange.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/ApproveSubscriptionChange.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/IssuePlatformInvoice.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/ProcessPlatformBillingGatewayEvent.php"),
  read("apps/platform/app/Domain/PlatformBilling/Actions/RecordPlatformBillingReconciliation.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/PlatformBillingController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/platform-billing-client.ts"),
  read("apps/mobile/lib/api/generated/platform_billing_api.dart"),
  read("app/saas-admin-workspace.tsx"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_2_PLATFORM_BILLING_ACCEPTANCE.md"),
  read("docs/migration/PHASE_2_PLATFORM_BILLING_MAP.md"),
  read("tools/data-reconciliation/fixtures/smart-school-platform-billing-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("platform billing migration adds immutable commercial records and forces tenant RLS", () => {
  for (const table of [
    "plan_versions",
    "subscription_change_requests",
    "platform_invoices",
    "platform_invoice_lines",
    "platform_ledger_entries",
    "platform_gateway_events",
    "platform_usage_snapshots",
    "platform_dunning_cases",
    "platform_billing_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  for (const tenantTable of [
    "subscription_change_requests",
    "platform_invoices",
    "platform_invoice_lines",
    "platform_ledger_entries",
    "platform_gateway_events",
    "platform_usage_snapshots",
    "platform_dunning_cases",
    "platform_billing_reconciliation_runs",
  ]) {
    assert.match(migration, new RegExp(`'${tenantTable}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.match(migration, /pending_plan_id/);
});

test("plan versions use minor units, content checksums and maker-checker publishing", () => {
  assert.match(stagePlan, /price_minor/);
  assert.match(stagePlan, /BillingEvidence::checksum/);
  assert.match(stagePlan, /version_key.*different commercial content/s);
  assert.match(approvePlan, /request and approval require different actors/);
  assert.match(approvePlan, /status' => 'retired'/);
  assert.match(approvePlan, /status' => 'published'/);
  assert.match(provider, /platform\.billing\.plans\.request/);
  assert.match(provider, /platform\.billing\.plans\.approve/);
});

test("subscription changes are optimistic, server-priced and actor separated", () => {
  assert.match(requestChange, /expected_subscription_version/);
  assert.match(requestChange, /Subscription version is stale/);
  assert.match(requestChange, /SubscriptionProrationCalculator/);
  assert.match(requestChange, /prorationCalculator->calculate/);
  assert.match(requestChange, /request_intent_checksum/);
  assert.match(requestChange, /proration_period_starts_at/);
  assert.match(requestChange, /requested_by_hash.*BillingEvidence::actorHash/);
  assert.match(requestChange, /whereIn\('status', \['published', 'retired'\]\)/);
  assert.match(requestChange, /effective_at.*calculatedAt/s);
  assert.match(requestChange, /pg_advisory_xact_lock/);
  assert.match(prorationMigration, /request_intent_checksum/);
  assert.match(prorationMigration, /proration_period_ends_at/);
  assert.match(prorationCalculator, /addMonthsNoOverflow/);
  assert.match(prorationCalculator, /addYearsNoOverflow/);
  assert.match(prorationCalculator, /remainingSeconds/);
  assert.match(prorationCalculator, /prorateMinorUnits/);
  assert.match(prorationTests, /uses the currently effective retired price when a newer published version is future-dated/);
  assert.match(prorationTests, /binds an exact subscription request replay to its original requester/);
  assert.match(prorationTests, /allows only one pending or scheduled change per subscription/);
  assert.match(prorationTests, /returns not found for missing subscription change references without creating billing records/);
  assert.match(requestChange, /if \(\$subscription === null\) \{\s*abort\(404\);/);
  assert.match(requestChange, /if \(\$targetVersion === null\) \{\s*abort\(404\);/);
  assert.match(approveChange, /if \(\$change === null\) \{\s*abort\(404\);/);
  assert.match(approveChange, /if \(\$subscription === null\) \{\s*abort\(404\);/);
  assert.match(approveChange, /quoted billing period has ended/);
  assert.match(requestChange, /A subscription change is already pending approval or scheduled/);
  assert.match(requestChange, /Plan-version currency must match/);
  assert.match(approveChange, /request and approval require different actors/);
  assert.match(approveChange, /pending_plan_id/);
  assert.match(approveChange, /feature_entitlements/);
});

test("platform invoices append exact lines and balanced immutable ledger entries", () => {
  assert.match(issueInvoice, /unit_amount_minor/);
  assert.match(issueInvoice, /net_amount_minor/);
  assert.match(issueInvoice, /tax_amount_minor/);
  assert.match(issueInvoice, /accounts_receivable/);
  assert.match(issueInvoice, /subscription_revenue/);
  assert.match(issueInvoice, /tax_payable/);
  assert.doesNotMatch(issueInvoice, /float|double|round\(/i);
  assert.match(reconciliationAction, /ledger_debit_minor.*ledger_credit_minor/s);
});

test("gateway settlement stores hashes, rejects replay and never trusts client payment truth", () => {
  assert.match(gatewayEvent, /PlatformBillingGatewayVerifier/);
  assert.match(gatewayEvent, /provider_event_id_hash/);
  assert.match(gatewayEvent, /hash\('sha256', \$input\['provider_event_id'\]\)/);
  assert.match(gatewayEvent, /cannot exceed the invoice balance/);
  assert.match(gatewayEvent, /cash_at_gateway/);
  assert.doesNotMatch(migration, /\$table->(?:text|string)\('(?:raw_payload|provider_event_id|signature)'/);
  assert.doesNotMatch(controller, /client_success|browser_success|payment_success_callback/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose the same seven billing operations", () => {
  const paths = [
    "/api/v1/platform/billing/plans/{plan}/versions",
    "/api/v1/platform/billing/plan-versions/{version}/approval",
    "/api/v1/platform/billing/subscriptions/{subscription}/change-requests",
    "/api/v1/platform/billing/subscription-change-requests/{change}/approval",
    "/api/v1/platform/billing/subscriptions/{subscription}/invoices",
    "/api/v1/platform/billing/gateway-events",
    "/api/v1/platform/billing/reconciliations",
  ];
  for (const path of paths) {
    const pattern = new RegExp(path.replaceAll("/", "\\/").replaceAll("{", "\\{"));
    assert.match(openapi, pattern);
  }
  for (const route of [
    "platform/billing/plans/",
    "platform/billing/plan-versions/",
    "platform/billing/subscriptions/",
    "platform/billing/subscription-change-requests/",
    "platform/billing/gateway-events",
    "platform/billing/reconciliations",
  ]) {
    assert.match(typescript, new RegExp(route.replaceAll("/", "\\/")));
    assert.match(dart, new RegExp(route.replaceAll("/", "\\/")));
  }
  for (const route of [
    "billing/plans/{plan}/versions",
    "billing/plan-versions/{version}/approval",
    "subscriptions/{subscription}/change-requests",
    "subscription-change-requests/{change}/approval",
    "subscriptions/{subscription}/invoices",
    "gateway-events",
    "reconciliations",
  ]) {
    assert.match(routes, new RegExp(route.replaceAll("/", "\\/").replaceAll("{", "\\{")));
  }
  for (const operation of [
    "stagePlanVersion",
    "approvePlanVersion",
    "requestSubscriptionChange",
    "approveSubscriptionChange",
    "issuePlatformInvoice",
    "processGatewayEvent",
    "recordBillingReconciliation",
  ]) {
    assert.match(controller + typescript + dart, new RegExp(operation));
  }
  assert.match(routes, /tenant\.context/);
  assert.match(controller, /X-Provider-Signature/);
});

test("SaaS Admin exposes interactive commercial truth without claiming provider runtime", () => {
  for (const label of [
    "Commercial truth center",
    "Maker-checker plan versions",
    "Expected-version subscription changes",
    "Immutable invoice & double-entry ledger",
    "Signed, replay-safe gateway events",
    "Source evidence only — provider runtime pending",
  ]) {
    assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  }
  assert.match(workspace, /setPlanStage/);
  assert.match(workspace, /setSubscriptionStage/);
  assert.match(workspace, /setInvoiceStage/);
  assert.match(workspace, /setReconciliationStage/);
  assert.match(delivery, /Platform subscription and billing completion/);
  assert.match(delivery, /Platform subscription and billing completion[\s\S]*state: "Source complete"/);
});

test("sanitized billing rehearsal passes 34 rows and 10 controls without claiming production", () => {
  const report = reconcilePlatformBilling(fixture);
  assert.equal(report.report_version, "phase-2-platform-billing-v1");
  assert.equal(report.summary.source_rows, 34);
  assert.equal(report.summary.target_rows, 34);
  assert.equal(report.summary.checks, 10);
  assert.equal(report.summary.passed_checks, 10);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.invoice_total_minor, 477700);
  assert.equal(report.summary.ledger_debit_minor, 709875);
  assert.equal(report.summary.ledger_credit_minor, 709875);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation blocks direct identifiers, money drift, replay and self approval", () => {
  const direct = structuredClone(fixture);
  direct.plans[0].email = "forbidden@example.test";
  let report = reconcilePlatformBilling(direct);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "direct_identifier_or_secret"));

  const forged = structuredClone(fixture);
  forged.invoices[1].total_minor += 1;
  forged.gateway_events.push(structuredClone(forged.gateway_events[0]));
  forged.change_requests[0].approved_by_hash = forged.change_requests[0].requested_by_hash;
  report = reconcilePlatformBilling(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "platform_invoice_control_drift"));
  assert.ok(report.review_items.some((item) => item.issue_type === "gateway_replay_or_settlement_error"));
  assert.ok(report.review_items.some((item) => item.issue_type === "subscription_change_governance_failed"));
});

test("acceptance and migration map preserve explicit runtime and data blockers", async () => {
  for (const file of [
    "docs/PHASE_2_PLATFORM_BILLING_ACCEPTANCE.md",
    "docs/migration/PHASE_2_PLATFORM_BILLING_MAP.md",
    "docs/migration/phase-2-platform-billing-sample-rehearsal-report.json",
    "apps/platform/app/Domain/PlatformBilling/Contracts/PlatformBillingGatewayVerifier.php",
  ]) {
    await access(new URL(file, projectRoot));
  }
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /Stripe, PayPal, JazzCash, Easypaisa and 2Checkout/);
  assert.match(acceptance, /must not be presented as live billing/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not ready for\s+production\*\*/);
});
