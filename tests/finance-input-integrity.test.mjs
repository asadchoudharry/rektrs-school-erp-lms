import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const [
  feeRequest,
  invoiceRequest,
  feeAction,
  invoiceAction,
  paymentRequest,
  paymentAction,
  calculator,
  numberAllocator,
  invoiceController,
  invoiceMigration,
  paymentMigration,
  openapi,
  typescript,
  dart,
] = await Promise.all([
  "apps/platform/app/Http/Requests/PublishFeePlanRequest.php",
  "apps/platform/app/Http/Requests/PostFamilyInvoiceRequest.php",
  "apps/platform/app/Domain/Finance/Actions/PublishFeePlan.php",
  "apps/platform/app/Domain/Finance/Actions/PostFamilyInvoice.php",
  "apps/platform/app/Http/Requests/RecordFamilyPaymentRequest.php",
  "apps/platform/app/Domain/Finance/Actions/RecordFamilyPayment.php",
  "apps/platform/app/Domain/Finance/Support/InvoiceLineCalculator.php",
  "apps/platform/app/Domain/Configuration/Support/TenantNumberAllocator.php",
  "apps/platform/app/Http/Controllers/Api/V1/Finance/FamilyFinanceController.php",
  "apps/platform/database/migrations/2026_08_01_010000_harden_finance_invoice_posting.php",
  "apps/platform/database/migrations/2026_08_01_020000_harden_finance_payment_posting.php",
  "packages/api-contracts/openapi.yaml",
  "packages/api-contracts/generated/typescript/admissions-finance-client.ts",
  "apps/mobile/lib/api/generated/admissions_finance_api.dart",
].map((path) => readFile(new URL(path, root), "utf8")));

test("fee-plan maker identity and published content are server controlled", () => {
  const openapiRequest = openapi
    .split("    PublishFeePlanRequest:\n")[1]
    .split("    FeePlanDocument:\n")[0];

  assert.doesNotMatch(feeRequest, /created_by/);
  assert.doesNotMatch(typescript, /created_by/);
  assert.match(feeAction, /'created_by' => \$actor->getKey\(\)/);
  assert.match(feeAction, /status' => 'draft'/);
  assert.match(feeAction, /created_by === \$actor->getKey\(\)/);
  assert.match(feeAction, /hash_equals\(\$this->planFingerprint\(\$plan\), \$this->inputFingerprint\(\$input\)\)/);
  assert.match(feeAction, /maker_checker_enforced/);
  assert.match(feeAction, /pg_advisory_xact_lock\(hashtextextended\(\?, 0\)\)/);
  assert.match(feeRequest, /'operation'.*'stage'.*'publish'/s);
  assert.match(typescript, /tax_profile\?: Record<string, unknown> \| null/);
  for (const field of [
    "operation",
    "academic_class_id",
    "version",
    "due_on",
    "refundable",
    "optional",
    "tax_profile",
  ]) {
    assert.match(openapiRequest, new RegExp(`\\n\\s+${field}:`));
  }
  assert.match(openapiRequest, /maxItems: 100/);
  assert.match(openapiRequest, /items:\n\s+type: object\n\s+additionalProperties: false/);
});

test("invoice totals are absent from write contracts and derived in integer minor units", () => {
  const openapiRequest = openapi
    .split("    PostFamilyInvoiceRequest:\n")[1]
    .split("    FinanceDocumentDocument:\n")[0];
  const typescriptRequest = typescript
    .split("export type PostFamilyInvoiceRequest = {")[1]
    .split("\n};", 1)[0];
  const typescriptDocumentFields = typescriptRequest.split("  lines: Array<{")[0];

  assert.doesNotMatch(invoiceRequest, /line_total_minor|^\s*'discount_minor'|^\s*'tax_minor'/m);
  assert.doesNotMatch(openapiRequest, /line_total_minor/);
  assert.doesNotMatch(typescriptRequest, /line_total_minor/);
  assert.doesNotMatch(typescriptDocumentFields, /^\s*discount_minor\?:|^\s*tax_minor\?:/m);
  for (const field of ["student_id", "admission_application_id", "fee_plan_line_id"]) {
    assert.match(openapiRequest, new RegExp(`\\n\\s+${field}:`));
  }
  assert.match(openapiRequest, /maxItems: 100/);
  assert.match(openapiRequest, /items:\n\s+type: object\n\s+additionalProperties: false/);
  assert.match(invoiceAction, /\$this->calculator->calculate\(\$input\['lines'\]\)/);
  assert.match(calculator, /intdiv\(\$scaledGross, self::QUANTITY_SCALE\)/);
  assert.match(calculator, /intdiv\(PHP_INT_MAX, \$unitAmount\)/);
  assert.match(calculator, /checkedAdd\(/);
  assert.match(invoiceRequest, /Rule::exists\('students', 'id'\)/);
  assert.match(invoiceRequest, /Rule::exists\('admission_applications', 'id'\)/);
  assert.match(invoiceRequest, /Rule::exists\('fee_plan_lines', 'id'\)/);
  assert.match(invoiceAction, /lockScopedReferences\(/);
  assert.match(invoiceAction, /fee_plans\.status', 'published'/);
  assert.match(invoiceAction, /whereNotNull\('household_id'\)[\s\S]*where\('household_id', \$account->household_id\)/);
  assert.match(calculator, /\$total !== \$subtotal - \$discount \+ \$tax/);
  assert.doesNotMatch(calculator, /float|double/i);
});

test("invoice posting is exact-replay-only and allocates server-owned numbers once", () => {
  const invoicePath = openapi
    .split("  /api/v1/finance/family-accounts/{account}/invoices:\n")[1]
    .split("  /api/v1/finance/family-accounts/{account}/payments:\n")[0];
  const openapiRequest = openapi
    .split("    PostFamilyInvoiceRequest:\n")[1]
    .split("    FinanceDocumentDocument:\n")[0];

  assert.match(invoiceController, /header\('Idempotency-Key'\)/);
  assert.match(invoiceController, /strlen\(\$idempotencyKey\) <= 180/);
  assert.match(invoiceController, /Response::HTTP_BAD_REQUEST/);
  assert.match(invoiceController, /\$result\['replayed'\].*Response::HTTP_OK.*Response::HTTP_CREATED/s);
  assert.match(invoiceAction, /pg_advisory_xact_lock\(hashtextextended\(\?, 0\)\)/);
  assert.match(invoiceAction, /Invoice replay payload does not match the original request/);
  assert.match(invoiceAction, /strlen\(\$idempotencyKey\) > 180/);
  assert.match(invoiceAction, /sequenceCode: 'FINANCE_INVOICE'/);
  assert.match(invoiceAction, /\$this->numberAllocator->allocate\(/);
  assert.match(numberAllocator, /tenant_number_allocations/);
  assert.match(invoiceAction, /'document_number' => \$numberAllocation\['rendered_number'\]/);
  assert.doesNotMatch(invoiceAction, /\$input\['document_number'\]/);
  assert.match(invoiceMigration, /request_key_hash/);
  assert.match(invoiceMigration, /request_fingerprint/);
  assert.match(invoiceMigration, /number_allocation_id/);
  assert.match(invoiceMigration, /finance_documents_request_evidence_complete/);
  assert.match(invoicePath, /parameters:[\s\S]*IdempotencyKey/);
  assert.match(openapi, /IdempotencyKey:[\s\S]*minLength: 16[\s\S]*maxLength: 180/);
  assert.match(invoicePath, /"201":[\s\S]*server-allocated document number/);
  assert.match(openapiRequest, /required: \[number_sequence_id, period_key, currency, issued_on, due_on, lines\]/);
  assert.doesNotMatch(openapiRequest, /\n\s+document_number:/);
  assert.match(typescript, /postFamilyInvoice\([\s\S]*idempotencyKey: string/);
  assert.match(typescript, /idempotencyKey\.length > 180/);
  assert.match(dart, /postFamilyInvoice\([\s\S]*required String idempotencyKey/);
  assert.match(dart, /idempotencyKey\.length > 180/);
});

test("payment posting is exact-replay-only and allocates server-owned receipts once", () => {
  const paymentPath = openapi
    .split("  /api/v1/finance/family-accounts/{account}/payments:\n")[1]
    .split("  /api/v1/finance/concessions/{concession}/decision:\n")[0];
  const openapiRequest = openapi
    .split("    RecordFamilyPaymentRequest:\n")[1]
    .split("    FinancePaymentDocument:\n")[0];

  assert.match(paymentAction, /pg_advisory_xact_lock\(hashtextextended\(\?, 0\)\)/);
  assert.match(paymentAction, /Payment replay payload does not match the original request/);
  assert.match(paymentAction, /This legacy payment key cannot be safely replayed/);
  assert.match(paymentAction, /sequenceCode: 'FINANCE_RECEIPT'/);
  assert.match(paymentAction, /\$this->numberAllocator->allocate\(/);
  assert.match(paymentAction, /'receipt_number' => \$numberAllocation\['rendered_number'\]/);
  assert.doesNotMatch(paymentAction, /\$input\['receipt_number'\]/);
  assert.match(paymentAction, /where\('currency', \$currency\)[\s\S]*lockForUpdate\(\)/);
  assert.match(paymentAction, /PHP_INT_MAX - \$allocated/);
  assert.match(paymentMigration, /request_key_hash/);
  assert.match(paymentMigration, /request_fingerprint/);
  assert.match(paymentMigration, /number_allocation_id/);
  assert.match(paymentMigration, /finance_payments_request_evidence_complete/);
  assert.match(paymentRequest, /sequence_code', 'FINANCE_RECEIPT'/);
  assert.match(paymentPath, /"200":[\s\S]*without another receipt, payment, allocation or ledger entry/);
  assert.match(paymentPath, /"201":[\s\S]*server-allocated receipt number/);
  assert.match(openapiRequest, /required: \[number_sequence_id, period_key, provider, channel, currency, amount_minor\]/);
  assert.doesNotMatch(openapiRequest, /\n\s+receipt_number:/);
  assert.doesNotMatch(typescript, /export type RecordFamilyPaymentRequest = \{[\s\S]*receipt_number:/);
  assert.match(typescript, /export type RecordFamilyPaymentRequest = \{[\s\S]*number_sequence_id: UUID/);
  assert.match(typescript, /recordFamilyPayment\([\s\S]*idempotencyKey: string/);
  assert.match(dart, /recordFamilyPayment\([\s\S]*required String idempotencyKey/);
});

test("every shared idempotency write satisfies the runtime table contract", async () => {
  const actions = await Promise.all([
    "apps/platform/app/Domain/Admissions/Actions/SubmitAdmissionApplication.php",
    "apps/platform/app/Domain/Finance/Actions/RecordFamilyPayment.php",
  ].map((path) => readFile(new URL(path, root), "utf8")));

  for (const action of actions) {
    const insert = action.split("DB::table('idempotency_keys')->insert([")[1].split("]);", 1)[0];
    assert.match(insert, /'id' => \(string\) Str::uuid7\(\)/);
    assert.match(insert, /'created_at' => now\(\)/);
    assert.match(insert, /'expires_at' => now\(\)->addDay\(\)/);
    assert.doesNotMatch(insert, /'updated_at'/);
  }
});
