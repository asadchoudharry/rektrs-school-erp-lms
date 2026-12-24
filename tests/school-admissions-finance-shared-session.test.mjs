import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [workspace, runtime, shell, layout, styles, provider, providers, controller, client] = await Promise.all([
  read("app/school-admissions-finance-workspace.tsx"),
  read("app/school-admissions-finance-runtime.ts"),
  read("app/school-app-shell.tsx"),
  read("app/layout.tsx"),
  read("app/school-admissions-finance-workspace.css"),
  read("apps/platform/app/Providers/AdmissionsFinanceWorkspaceRouteServiceProvider.php"),
  read("apps/platform/bootstrap/providers.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Finance/AdmissionsFinanceWorkspaceContextController.php"),
  read("packages/api-contracts/generated/typescript/admissions-finance-client.ts"),
]);

test("admissions and finance canonical routes reuse the one School session", () => {
  assert.match(shell, /import SchoolAdmissionsFinanceWorkspace/);
  assert.match(shell, /route\.id === "admissions" \|\| route\.id === "finance"/);
  assert.match(shell, /dedicatedSis \|\| dedicatedAcademic \|\| dedicatedAdmissionsFinance/);
  assert.match(shell, /<SchoolAdmissionsFinanceWorkspace session=\{session\} routeId=\{route\.id\} \/>/);
  assert.match(workspace, /session\.clients\.admissionsFinance/);
  assert.match(workspace, /session\.clients\.sis/);
  assert.doesNotMatch(workspace + runtime, /connectAdmissionsFinanceRuntime|AcademicRuntimeCredentials|school-erp-web-admissions-finance|\/api\/v1\/auth\/tokens/);
  assert.doesNotMatch(workspace + runtime, /localStorage|sessionStorage|indexedDB/i);
});

test("workspace context resolves technical numbering references without exposing counters or hashes", () => {
  assert.match(provider, /api\/v1\/finance/);
  assert.match(provider, /auth:sanctum/);
  assert.match(provider, /tenant\.context/);
  assert.match(provider, /tenant\.access/);
  assert.match(provider, /workspace-context/);
  assert.match(providers, /AdmissionsFinanceWorkspaceRouteServiceProvider::class/);
  for (const code of ["ADMISSION_APPLICATION", "STUDENT", "HOUSEHOLD", "FAMILY_ACCOUNT", "FINANCE_INVOICE", "FINANCE_RECEIPT"]) {
    assert.match(controller, new RegExp(code));
  }
  assert.match(controller, /where\('tenant_id', \$tenantId\)/);
  assert.match(controller, /where\('scope_type', \$scopeType\)/);
  assert.match(controller, /where\('scope_id', \$scopeId\)/);
  assert.match(controller, /select\(\['id', 'sequence_code'\]\)/);
  assert.doesNotMatch(controller, /select\([^\n]*next_value/);
  assert.doesNotMatch(controller, /select\([^\n]*sequence_key_hash/);
  assert.doesNotMatch(controller, /SECURITY DEFINER|BYPASSRLS|DISABLE ROW LEVEL SECURITY/i);
  assert.match(runtime, /\/api\/v1\/finance\/workspace-context/);
  assert.match(runtime, /X-Academic-Session-ID/);
});

test("admissions workflow is live-only and keeps enrollment conversion atomic", () => {
  for (const method of ["getAdmissionsOverview", "getAdmissionApplications", "submitAdmissionApplication", "transitionAdmissionApplication", "convertAcceptedAdmission"]) {
    assert.match(workspace, new RegExp(method));
    assert.match(client, new RegExp(method));
  }
  assert.match(workspace, /server-owned application number/i);
  assert.match(workspace, /Accepted → enrolled conversion/);
  assert.match(workspace, /student_number_sequence_id/);
  assert.match(workspace, /household_number_sequence_id/);
  assert.match(workspace, /family_account_number_sequence_id/);
  assert.match(workspace, /academic_section_id/);
  assert.doesNotMatch(workspace, /applicationSeed|familySeed|ledgerSeed|adjustmentSeed|rehearsal data|sample applicant/i);
  assert.doesNotMatch(workspace, />Tenant ID<|>Institution ID<|>Campus ID<|>Sequence ID<|>Academic Session ID</i);
});

test("finance workspace exposes governed plans, ledger, collections, adjustments and operations", () => {
  for (const method of [
    "getFinanceOverview", "getFeePlans", "getFamilyAccounts", "getFamilyAccount", "getFinanceAdjustments", "getFinanceOperations",
    "publishFeePlan", "assignFeePlan", "postFamilyInvoice", "recordFamilyPayment", "queueFinanceReceipt",
    "decideFeeConcession", "decideFinanceRefund", "createFeeReminderCampaign", "decideFeeReminderCampaign",
    "requestFinancePeriodClose", "decideFinancePeriodClose", "queueFinanceExport",
  ]) {
    assert.match(workspace, new RegExp(method));
    assert.match(client, new RegExp(method));
  }
  assert.match(workspace, /strictMajorToMinor/);
  assert.match(runtime, /Number\.isSafeInteger/);
  assert.match(workspace, /IMMUTABLE FAMILY LEDGER/);
  assert.match(workspace, /server-owned invoice number/i);
  assert.match(workspace, /server-owned receipt number/i);
  assert.match(workspace, /does not invent a request-creation endpoint/i);
  assert.match(workspace, /no download endpoint is invented/i);
});

test("portal finance stays minimum-disclosure and never requests staff workspace context", () => {
  assert.match(workspace, /const portalSelf = hasPermission\(session, "sis\.portal\.self"\)/);
  assert.match(workspace, /const portalOnly = portalSelf && !staffFinance/);
  assert.match(workspace, /if \(admissionsRead \|\| staffFinance\)/);
  assert.match(workspace, /staffFinance \|\| portalSelf/);
  assert.match(workspace, /staff workflow not exposed/);
  assert.match(workspace, /Only accounts linked to this signed-in identity are returned/);
  assert.doesNotMatch(runtime, /guardian_email_encrypted|guardian_phone_encrypted|provider_reference|next_value|sequence_key_hash/);
});

test("workspace capabilities preserve distinct maker checker authorities", () => {
  for (const permission of [
    "admissions.applications.create", "admissions.applications.decide", "sis.students.enroll", "finance.family_accounts.manage",
    "finance.fee_plans.read", "finance.fee_plans.publish", "finance.fee_assignments.manage", "finance.invoices.post",
    "finance.payments.collect", "finance.adjustments.read", "finance.concessions.decide", "finance.refunds.decide",
    "finance.operations.read", "finance.receipts.generate", "finance.reminders.manage", "finance.reminders.approve",
    "finance.accounting_periods.request_close", "finance.accounting_periods.close", "finance.exports.generate",
  ]) assert.match(controller, new RegExp(permission.replaceAll(".", "\\.")));
  assert.match(controller, /convert_application/);
  assert.match(controller, /request_period_close/);
  assert.match(controller, /decide_period_close/);
  assert.match(controller, /approve_reminders/);
});

test("admissions finance workspace styling is globally loaded and responsive", () => {
  assert.match(layout, /school-admissions-finance-workspace\.css/);
  assert.match(styles, /school-finance-workspace/);
  assert.match(styles, /@media\(max-width:620px\)/);
  assert.match(styles, /prefers-reduced-motion/);
});
