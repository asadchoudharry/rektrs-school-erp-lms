import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("admissions and finance expose eight role-scoped read routes", async () => {
  const routes = await read("apps/platform/routes/api.php");
  for (const [path, action] of [
    ["admissions/overview", "admissionsOverview"],
    ["admissions/applications", "applications"],
    ["finance/overview", "financeOverview"],
    ["finance/fee-plans", "feePlans"],
    ["finance/family-accounts',", "familyAccounts"],
    ["finance/family-accounts/{account}", "familyAccount"],
    ["finance/adjustments", "adjustments"],
    ["finance/operations", "operations"],
  ]) {
    assert.match(routes, new RegExp(`Route::get\\('${path.replace(/[{}]/g, "\\$&")}.*${action}`, "s"));
  }
});

test("read controller locks institution, campus, session and portal family scope", async () => {
  const controller = await read("apps/platform/app/Http/Controllers/Api/V1/Finance/AdmissionsFinanceQueryController.php");
  for (const permission of [
    "admissions.applications.read",
    "finance.fee_plans.read",
    "finance.family_accounts.read",
    "finance.adjustments.read",
    "finance.operations.read",
  ]) assert.match(controller, new RegExp(permission.replaceAll(".", "\\.")));
  assert.match(controller, /TenantContext::class/);
  assert.match(controller, /institutionId\(\)/);
  assert.match(controller, /campusId\(\)/);
  assert.match(controller, /academicSessionId\(\)/);
  assert.match(controller, /SisPortalIdentity::query\(\)/);
  assert.match(controller, /where\('user_id', \$request->user\(\)->getKey\(\)\)/);
  assert.match(controller, /where\('household_id', \$householdId\)/);
  assert.match(controller, /Family account not found in the authorized scope/);
});

test("read responses preserve minimum disclosure and immutable accounting evidence", async () => {
  const controller = await read("apps/platform/app/Http/Controllers/Api/V1/Finance/AdmissionsFinanceQueryController.php");
  assert.match(controller, /ledger_entries/);
  assert.match(controller, /document_checklist/);
  assert.match(controller, /gateway_profiles/);
  assert.match(controller, /artifact_checksum/);
  assert.doesNotMatch(controller, /guardian_email_encrypted|guardian_phone_encrypted|email_ciphertext|phone_ciphertext/);
  assert.doesNotMatch(controller, /secret_reference|artifact_path|artifact_disk|destination_hash|provider_reference/);
});

test("permissions, OpenAPI and typed clients stay aligned on connected reads", async () => {
  const [provider, openapi, typescript, dart] = await Promise.all([
    read("apps/platform/app/Providers/AppServiceProvider.php"),
    read("packages/api-contracts/openapi.yaml"),
    read("packages/api-contracts/generated/typescript/admissions-finance-client.ts"),
    read("apps/mobile/lib/api/generated/admissions_finance_api.dart"),
  ]);
  for (const permission of ["admissions.applications.read", "finance.fee_plans.read", "finance.family_accounts.read", "finance.adjustments.read", "finance.operations.read"]) {
    assert.match(provider, new RegExp(permission.replaceAll(".", "\\.")));
  }
  for (const operation of [
    "getAdmissionsOverview",
    "listAdmissionApplications",
    "getFinanceOverview",
    "listFeePlans",
    "listFamilyAccounts",
    "getFamilyAccount",
    "listFinanceAdjustments",
    "getFinanceOperations",
  ]) assert.match(openapi, new RegExp(`operationId: ${operation}`));
  for (const method of ["getAdmissionsOverview", "getAdmissionApplications", "getFinanceOverview", "getFeePlans", "getFamilyAccounts", "getFamilyAccount", "getFinanceAdjustments", "getFinanceOperations"]) {
    assert.match(typescript, new RegExp(`${method}\\(`));
    assert.match(dart, new RegExp(`${method}\\(`));
  }
  assert.match(typescript, /method: "GET" \| "POST"/);
  assert.match(dart, /transport\.request\(\s*'GET'/s);
});

test("connected UI uses in-memory authentication and real read/write adapters", async () => {
  const [runtime, workspace] = await Promise.all([
    read("app/admissions-finance-runtime.ts"),
    read("app/admissions-finance-workspace.tsx"),
  ]);
  assert.match(runtime, /connectAdmissionsFinanceRuntime/);
  assert.match(runtime, /school-erp-web-admissions-finance/);
  assert.doesNotMatch(runtime, /localStorage|sessionStorage|indexedDB/i);
  for (const method of ["getAdmissionsOverview", "getAdmissionApplications", "getFinanceOverview", "getFeePlans", "getFamilyAccounts", "getFinanceAdjustments", "getFinanceOperations"]) {
    assert.match(workspace, new RegExp(`client\\.${method}`));
  }
  assert.match(workspace, /transitionAdmissionApplication/);
  assert.match(workspace, /publishFeePlan/);
  assert.match(workspace, /postFamilyInvoice/);
  assert.match(workspace, /recordFamilyPayment/);
  assert.match(workspace, /decideFeeConcession/);
  assert.match(workspace, /decideFinanceRefund/);
  assert.match(workspace, /requestFinancePeriodClose/);
  assert.match(workspace, /queueFinanceExport/);
  assert.match(workspace, /rehearsal data until Laravel is connected/i);
  assert.match(workspace, /PostgreSQL\/Valkey acceptance.*remain separate external gates/i);
});

test("connected role failures cannot silently become full feature acceptance", async () => {
  const workspace = await read("app/admissions-finance-workspace.tsx");
  assert.match(workspace, /Promise\.allSettled/);
  assert.match(workspace, /role-restricted views were withheld/);
  assert.match(workspace, /No family accounts visible/);
  assert.match(workspace, /No applications visible/);
  assert.match(workspace, /Accepted applications require the connected atomic conversion form/);
  assert.match(workspace, /no rehearsal job was created/i);
  assert.match(workspace, /no rehearsal campaign was scheduled/i);
});
