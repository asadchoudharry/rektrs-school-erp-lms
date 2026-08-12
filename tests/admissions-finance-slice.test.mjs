import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileAdmissionsFinanceExport } from "../tools/data-reconciliation/reconcile_admissions_finance.mjs";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 5 migration normalizes admissions, ledger finance and forced tenant RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_030000_create_admissions_finance.php",
  );

  for (const table of [
    "admission_campaigns",
    "admission_applications",
    "admission_application_events",
    "fee_plans",
    "fee_plan_lines",
    "family_accounts",
    "finance_documents",
    "finance_document_lines",
    "finance_ledger_entries",
    "fee_concessions",
    "finance_payments",
    "finance_payment_allocations",
    "finance_refunds",
    "payment_gateway_events",
    "finance_migration_batches",
    "finance_migration_reviews",
    "finance_outbox",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("finance schema uses integer minor units and one-sided immutable ledger entries", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_030000_create_admissions_finance.php",
  );
  assert.match(migration, /amount_minor/);
  assert.match(migration, /debit_minor/);
  assert.match(migration, /credit_minor/);
  assert.match(migration, /\(debit_minor = 0\) <> \(credit_minor = 0\)/);
  assert.doesNotMatch(migration, /decimal\(|float\(|double\(/i);
  assert.match(migration, /unique\(\['tenant_id', 'reference_type', 'reference_id', 'entry_type'\]\)/);
});

test("admission submission is idempotent, duplicate-aware and encrypts guardian contacts", async () => {
  const action = await text(
    "apps/platform/app/Domain/Admissions/Actions/SubmitAdmissionApplication.php",
  );
  const model = await text(
    "apps/platform/app/Domain/Admissions/Models/AdmissionApplication.php",
  );
  assert.match(action, /authorize\('admissions\.applications\.create'\)/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /possible duplicate application requires admissions review/i);
  assert.match(action, /admission\.application\.submitted/);
  assert.match(action, /AdmissionApplicationEvent::query\(\)->create/);
  assert.match(model, /guardian_email_encrypted' => 'encrypted'/);
  assert.match(model, /guardian_phone_encrypted' => 'encrypted'/);
});

test("admission decision flow is maker-checker controlled and enrollment requires conversion", async () => {
  const [action, conversion] = await Promise.all([
    text("apps/platform/app/Domain/Admissions/Actions/TransitionAdmissionApplication.php"),
    text("apps/platform/app/Domain/Admissions/Actions/ConvertAcceptedAdmission.php"),
  ]);
  for (const state of [
    "under_review",
    "interview",
    "waitlisted",
    "offered",
    "accepted",
  ]) {
    assert.match(action, new RegExp(`'${state}'`));
  }
  assert.match(action, /'accepted' => \[\]/);
  assert.doesNotMatch(action, /'accepted' => \['enrolled'\]/);
  assert.match(conversion, /'status' => 'enrolled'/);
  assert.match(action, /Maker-checker control requires a different admissions decision maker/);
  assert.match(action, /admission\.application\.transitioned/);
});

test("fee plans are versioned, minor-unit and separately published", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/PublishFeePlan.php",
  );
  const request = await text("apps/platform/app/Http/Requests/PublishFeePlanRequest.php");
  assert.match(action, /authorize\('finance\.fee_plans\.publish'\)/);
  assert.match(action, /Maker-checker control requires a different fee-plan publisher/);
  assert.match(action, /amount_minor/);
  assert.match(action, /status' => 'draft'/);
  assert.match(action, /status' => 'published'/);
  assert.match(action, /created_by' => \$actor->getKey\(\)/);
  assert.match(action, /hash_equals\(\$this->planFingerprint\(\$plan\), \$this->inputFingerprint\(\$input\)\)/);
  assert.match(action, /finance\.fee_plan\.published/);
  assert.doesNotMatch(request, /created_by/);
  assert.doesNotMatch(action, /float|double/i);
});

test("invoice posting creates document lines and one immutable debit", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/PostFamilyInvoice.php",
  );
  assert.match(action, /authorize\('finance\.invoices\.post'\)/);
  assert.match(action, /FamilyAccount::query\(\)[\s\S]*lockForUpdate/);
  assert.match(action, /InvoiceLineCalculator/);
  assert.match(action, /\$calculation\['total_minor'\]/);
  assert.match(action, /FinanceDocumentLine::query\(\)->create/);
  assert.match(action, /'line_total_minor' => \$line\['line_total_minor'\]/);
  assert.match(action, /entry_type' => 'charge'/);
  assert.match(action, /debit_minor' => \$total/);
  assert.match(action, /finance\.invoice\.posted/);
});

test("payments are idempotent, currency-safe and bounded by open balances", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/RecordFamilyPayment.php",
  );
  assert.match(action, /authorize\('finance\.payments\.collect'\)/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /Allocations cannot exceed the positive payment amount/);
  assert.match(action, /Allocation exceeds open balance/);
  assert.match(action, /Payment currency must match the family account/);
  assert.match(action, /entry_type' => 'payment'/);
  assert.match(action, /credit_minor' => \$amount/);
});

test("gateway events verify signatures and reject replay before collection", async () => {
  const contract = await text(
    "apps/platform/app/Domain/Finance/Contracts/PaymentGatewayVerifier.php",
  );
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/ProcessPaymentGatewayEvent.php",
  );
  assert.match(contract, /verify\(string \$provider/);
  assert.match(contract, /normalize\(string \$provider/);
  assert.match(action, /Gateway signature verification failed/);
  assert.match(action, /provider_event_id/);
  assert.match(action, /signature_hash/);
  assert.match(action, /payload_hash/);
  assert.match(action, /pg_advisory_xact_lock\(hashtextextended\(\?, 0\)\)/);
  assert.match(action, /Gateway event replay payload does not match the original event/);
  assert.match(action, /replayed' => true/);
  assert.match(action, /idempotencyKey: 'gateway:'\.hash\('sha256'/);
  assert.match(action, /sequence_code', 'FINANCE_RECEIPT'/);
  assert.doesNotMatch(action, /'receipt_number' => \$normalized/);
});

test("concessions and refunds preserve maker-checker and balance boundaries", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/DecideFinanceAdjustment.php",
  );
  assert.match(action, /authorize\('finance\.concessions\.decide'\)/);
  assert.match(action, /authorize\('finance\.refunds\.decide'\)/);
  assert.match(action, /Concession exceeds the open document balance/);
  assert.match(action, /Refund exceeds the refundable payment balance/);
  assert.match(action, /Maker-checker control requires a different adjustment approver/);
  assert.match(action, /entry_type' => 'concession'/);
  assert.match(action, /entry_type' => 'refund'/);
});

test("Phase 5 routes, OpenAPI and typed clients expose matching operations", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/admissions-finance-client.ts",
  );
  const dart = await text(
    "apps/mobile/lib/api/generated/admissions_finance_api.dart",
  );
  for (const operation of [
    "submitAdmissionApplication",
    "transitionAdmissionApplication",
    "publishFeePlan",
    "postFamilyInvoice",
    "recordFamilyPayment",
    "decideFeeConcession",
    "decideFinanceRefund",
  ]) {
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(routes, /admissions\/applications/);
  assert.match(routes, /finance\/family-accounts\/\{account\}\/payments/);
  assert.match(typescript, /Money values must be non-negative safe integers in minor units/);
  assert.match(dart, /Money values must be non-negative integer minor units/);
});

test("finance reconciliation blocks unsafe money, references, identities and allocations", async () => {
  const fixture = JSON.parse(
    await text(
      "tools/data-reconciliation/fixtures/smart-school-admissions-finance-sanitized-sample.json",
    ),
  );
  const first = reconcileAdmissionsFinanceExport(fixture);
  const second = reconcileAdmissionsFinanceExport(fixture);
  assert.equal(first.source_fingerprint, second.source_fingerprint);
  assert.equal(first.contains_direct_identifiers, false);
  assert.equal(first.summary.ready_for_import, false);
  assert.ok(first.review_items.some((item) => item.issue_type === "orphan_finance_reference"));
  assert.ok(first.review_items.some((item) => item.issue_type === "duplicate_payment_identity"));
  assert.ok(first.review_items.some((item) => item.issue_type === "payment_overallocated"));
  assert.ok(first.review_items.some((item) => item.issue_type === "invalid_ledger_direction"));
  assert.ok(first.review_items.some((item) => item.issue_type === "document_ledger_control_total_mismatch"));
});

test("product exposes interactive Phase 5 workflows and honest acceptance boundaries", async () => {
  const shell = await text("app/platform-shell.tsx");
  const workspace = await text("app/admissions-finance-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  const deliveryWorkspace = await text("app/delivery-workspace.tsx");
  const acceptance = await text("docs/PHASE_5_ACCEPTANCE.md");
  const adr = await text("docs/adr/ADR-0005-ledger-first-school-finance.md");

  assert.match(shell, /<AdmissionsFinanceWorkspace/);
  assert.match(workspace, /Application decision pipeline/);
  assert.match(workspace, /Versioned fee-plan composer/);
  assert.match(workspace, /Family collection register/);
  assert.match(workspace, /Family sub-ledger/);
  assert.match(workspace, /Concessions & refunds/);
  assert.match(workspace, /Post and allocate payment/);
  assert.match(delivery, /Admissions, fees, payments & finance/);
  assert.match(deliveryWorkspace, /PHASE 6 LMS, LIVE CLASS & COMMUNICATION SLICE/i);
  assert.match(delivery, /title: "Admissions, fees, payments & finance"[\s\S]*status: "In progress"/);
  assert.match(acceptance, /source controls are implemented and executable runtime acceptance is pending/i);
  assert.match(adr, /append-only/i);
  assert.match(acceptance, /Pending PostgreSQL\/Pest\/RLS/);
});
