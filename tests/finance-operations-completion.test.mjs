import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 5 completion migration adds operational finance tables with forced tenant RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_040000_complete_admissions_finance_operations.php",
  );

  for (const table of [
    "payment_gateway_profiles",
    "fee_assignments",
    "finance_receipt_jobs",
    "fee_reminder_campaigns",
    "fee_reminder_deliveries",
    "finance_accounting_periods",
    "finance_export_jobs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
  assert.match(migration, /secret_reference/);
  assert.doesNotMatch(migration, /client_secret|merchant_password|private_key/i);
});

test("fee assignment is published-plan-only, currency-safe and idempotent", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/AssignFeePlan.php",
  );
  assert.match(action, /authorize\('finance\.fee_assignments\.manage'\)/);
  assert.match(action, /Only a published fee plan may be assigned/);
  assert.match(action, /Fee plan and family account currencies must match/);
  assert.match(action, /where\('assignment_key'/);
  assert.match(action, /request_fingerprint_version' => 2/);
  assert.match(action, /legacyRequestFingerprint/);
  assert.match(action, /Hash the caller's stable intent/);
  assert.match(action, /replayed' => true/);
  assert.match(action, /finance\.fee_plan\.assigned/);
});

test("receipt and export jobs are purpose-limited, checksummed and expiring", async () => {
  const receipt = await text(
    "apps/platform/app/Domain/Finance/Actions/QueueFinanceReceipt.php",
  );
  const receiptJob = await text(
    "apps/platform/app/Jobs/Finance/RenderFinanceReceipt.php",
  );
  const exportAction = await text(
    "apps/platform/app/Domain/Finance/Actions/QueueFinanceExport.php",
  );
  const exportJob = await text(
    "apps/platform/app/Jobs/Finance/RenderFinanceExport.php",
  );

  assert.match(receipt, /only be rendered from a posted payment/i);
  assert.match(receipt, /now\(\)->addHours\(24\)/);
  assert.match(receiptJob, /artifact_checksum/);
  assert.match(receiptJob, /artifact_window_expired/);
  assert.match(exportAction, /An export purpose is required/);
  assert.match(exportAction, /now\(\)->addHours\(24\)/);
  assert.match(exportJob, /artifact_checksum/);
  assert.match(exportJob, /finance\.export\.rendered/);
});

test("fee reminder governance preserves consent, quiet hours, hashing and maker-checker", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_040000_complete_admissions_finance_operations.php",
  );
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/ScheduleFeeReminderCampaign.php",
  );
  assert.match(migration, /consent_basis/);
  assert.match(migration, /quiet_hours_start/);
  assert.match(migration, /destination_hash/);
  assert.doesNotMatch(migration, /destination_encrypted|recipient_phone|recipient_email/);
  assert.match(action, /Maker-checker control requires a different reminder approver/);
  assert.match(action, /hash_only_until_delivery/);
});

test("accounting close blocks unresolved finance events and requires a separate closer", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/CloseFinanceAccountingPeriod.php",
  );
  assert.match(action, /payment_gateway_events/);
  assert.match(action, /finance_outbox/);
  assert.match(action, /fully resolved before close review/);
  assert.match(action, /SUM\(debit_minor\)/);
  assert.match(action, /SUM\(credit_minor\)/);
  assert.match(action, /Maker-checker control requires a different accounting-period closer/);
  assert.match(action, /finance\.accounting_period\.decided/);
});

test("gateway catalog covers every required provider with explicit verification profiles", async () => {
  const catalog = await text(
    "apps/platform/app/Domain/Finance/Support/PaymentGatewayAdapterCatalog.php",
  );
  for (const provider of ["jazzcash", "easypaisa", "stripe", "paypal", "2checkout"]) {
    assert.match(catalog, new RegExp(`'${provider}'`));
  }
  assert.match(catalog, /hmac_sha256_pp_fields/);
  assert.match(catalog, /raw_body_stripe_signature/);
  assert.match(catalog, /raw_body_certificate_or_verify_api/);
  assert.match(catalog, /official_ipn_hash/);
  assert.match(catalog, /Unsupported payment gateway provider/);
});

test("Phase 5 completion routes, OpenAPI and typed clients stay aligned", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/admissions-finance-client.ts",
  );
  const dart = await text(
    "apps/mobile/lib/api/generated/admissions_finance_api.dart",
  );

  for (const operation of [
    "assignFeePlan",
    "queueFinanceReceipt",
    "createFeeReminderCampaign",
    "decideFeeReminderCampaign",
    "requestFinancePeriodClose",
    "decideFinancePeriodClose",
    "queueFinanceExport",
  ]) {
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(routes, /finance\/fee-plans\/\{plan\}\/assignments/);
  assert.match(routes, /finance\/payments\/\{payment\}\/receipt-jobs/);
  assert.match(routes, /finance\/reminder-campaigns/);
  assert.match(routes, /finance\/accounting-periods/);
  assert.match(routes, /finance\/export-jobs/);
});

test("interactive finance operations and delivery evidence expose honest boundaries", async () => {
  const workspace = await text("app/admissions-finance-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  const acceptance = await text("docs/PHASE_5_ACCEPTANCE.md");
  const phaseStatus = await text("docs/PHASE_STATUS.md");

  assert.match(workspace, /Payment gateway adapters/);
  assert.match(workspace, /Receipt evidence/);
  assert.match(workspace, /Fee reminders/);
  assert.match(workspace, /Accounting close/);
  assert.match(workspace, /Finance exports/);
  assert.match(delivery, /title: "Admissions, fees, payments & finance"[\s\S]*status: "In progress"/);
  assert.match(acceptance, /Phase 5 is \*\*in progress[\s\S]*acceptance remain pending/i);
  assert.match(phaseStatus, /official provider sandbox fixtures/);
  assert.match(acceptance, /Official raw sandbox fixtures/);
});


test("bulk fee assignment is bounded, atomic, replay-safe and contract-aligned", async () => {
  const [action, lock, request, controller, routes, openapi, typescript, dart] = await Promise.all([
    text("apps/platform/app/Domain/Finance/Actions/BulkAssignFeePlan.php"),
    text("apps/platform/app/Domain/Finance/Support/FeeAssignmentIdentityLock.php"),
    text("apps/platform/app/Http/Requests/BulkAssignFeePlanRequest.php"),
    text("apps/platform/app/Http/Controllers/Api/V1/Finance/FinanceOperationsController.php"),
    text("apps/platform/routes/api.php"),
    text("packages/api-contracts/openapi.yaml"),
    text("packages/api-contracts/generated/typescript/admissions-finance-client.ts"),
    text("apps/mobile/lib/api/generated/admissions_finance_api.dart"),
  ]);

  assert.match(action, /use App\\Contracts\\Tenancy\\TenantContext/);
  assert.match(action, /app\(TenantContext::class\)/);
  assert.match(action, /count\(\$items\) > 100/);
  assert.match(action, /lockHashes\(\$tenantId, \$assignmentHashes\)/);
  assert.match(action, /orderBy\('id'\)/);
  assert.match(action, /DB::transaction/);
  assert.match(action, /created_count/);
  assert.match(action, /replayed_count/);
  assert.match(lock, /sort\(\$hashes, SORT_STRING\)/);
  assert.match(lock, /pg_advisory_xact_lock/);
  assert.match(request, /assignments\.\*\.assignment_key/);
  assert.match(controller, /function bulkAssign/);
  assert.match(routes, /finance\/fee-plans\/\{plan\}\/bulk-assignments/);
  assert.match(openapi, /operationId: bulkAssignFeePlan/);
  assert.match(typescript, /bulkAssignFeePlan\(/);
  assert.match(dart, /bulkAssignFeePlan\(/);
});


test("fee-assignment replay suite covers versioned intent, fail-closed and bounded bulk edges", async () => {
  const action = await text(
    "apps/platform/app/Domain/Finance/Actions/AssignFeePlan.php",
  );
  const bulk = await text(
    "apps/platform/app/Domain/Finance/Actions/BulkAssignFeePlan.php",
  );
  const tests = await text(
    "apps/platform/tests/Feature/FeeAssignmentReplayIntegrityTest.php",
  );

  assert.match(action, /request_fingerprint_version' => 2/);
  assert.match(action, /1 => \$this->legacyRequestFingerprint/);
  assert.match(action, /2 => \$requestFingerprint/);
  assert.match(action, /default => null/);
  assert.match(action, /matchesAuditEvidence/);
  assert.match(tests, /immutable assignment audit fingerprint evidence/);
  assert.match(tests, /unknown fingerprint version/);
  assert.match(tests, /different family account/);
  assert.match(tests, /surrounding whitespace/);
  assert.match(tests, /duplicate canonical assignment keys/);
  assert.match(tests, /above one hundred rows/);
  assert.match(tests, /fingerprint version in the immutable assignment audit event/);
  assert.equal((tests.match(/\bit\(/g) || []).length, 23);
  assert.equal((action.match(/request_fingerprint_version' => 2/g) || []).length, 2);
  assert.match(bulk, /count\(\$items\) < 1 \|\| count\(\$items\) > 100/);
});
