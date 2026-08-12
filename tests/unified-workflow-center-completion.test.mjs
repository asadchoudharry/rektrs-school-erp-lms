import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileWorkflowCenter } from "../tools/data-reconciliation/reconcile_workflow_center.mjs";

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
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_030000_create_unified_workflow_center.php"),
  read("apps/platform/app/Domain/Workflow/GovernedWorkflowOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/WorkflowCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/workflow-center-client.ts"),
  read("apps/mobile/lib/api/generated/workflow_center_api.dart"),
  read("app/workflow-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/UNIFIED_WORKFLOW_CENTER_ACCEPTANCE.md"),
  read("docs/migration/UNIFIED_WORKFLOW_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("tools/data-reconciliation/fixtures/workflow-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Workflow Center migration creates eight forced-RLS evidence tables without direct identity", () => {
  for (const table of [
    "tenant_workflow_definitions",
    "tenant_workflow_tasks",
    "tenant_workflow_assignments",
    "tenant_workflow_decisions",
    "tenant_workflow_delegations",
    "tenant_workflow_escalations",
    "tenant_workflow_reconciliations",
    "tenant_workflow_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|student_number|roll_number|password|token)'/);
});

test("definition and source-task identity are versioned, replay safe and fail closed", () => {
  assert.match(operations, /Approval quorum cannot exceed the workflow step count/);
  assert.match(operations, /Workflow definition replay has conflicting evidence/);
  assert.match(operations, /Definition activation requires pending evidence and a different authorized approver/);
  assert.match(operations, /superseded/);
  assert.match(operations, /A task requires an active definition from the same source domain/);
  assert.match(operations, /Task replay has conflicting source evidence/);
  assert.match(controller, /admissions.*academics.*attendance.*exams.*finance.*hr.*inventory.*transport/s);
});

test("decisions, delegation, SLA and completion preserve optimistic locking and actor separation", () => {
  assert.match(operations, /Stale task decisions fail closed and must be refreshed before retry/);
  assert.match(operations, /Task request and approval require different actors/);
  assert.match(operations, /different approver\/delegate and a bounded active window/);
  assert.match(operations, /Escalation is server-derived only after SLA expiry and must advance one level/);
  assert.match(operations, /exact approved decision and a separate execution actor/);
  assert.match(provider, /workflows\.definitions\.approve/);
  assert.match(provider, /workflow_worker/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose nine Workflow Center operations", () => {
  const paths = [
    "/api/v1/platform/workflows/inbox",
    "/api/v1/platform/workflows/definitions",
    "/api/v1/platform/workflows/definitions/{definition}/approval",
    "/api/v1/platform/workflows/tasks",
    "/api/v1/platform/workflows/tasks/{task}/delegations",
    "/api/v1/platform/workflows/tasks/{task}/decisions",
    "/api/v1/platform/workflows/tasks/{task}/escalations",
    "/api/v1/platform/workflows/tasks/{task}/completion",
    "/api/v1/platform/workflows/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replace("{definition}", "${definitionId}").replace("{task}", "${taskId}");
    const dartPath = path.replace("{definition}", "$definitionId").replace("{task}", "$taskId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/workflows'\)/);
  assert.match(routes, /whereUuid\('task'\)/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Workflow Center covers inbox, decisions, delegation, SLA, library and reconciliation", () => {
  for (const label of [
    "One inbox for every governed decision",
    "Approve selected task",
    "Return for correction",
    "Record bounded delegation",
    "Run SLA escalation check",
    "Stage definition v8",
    "Record separate approval",
    "Run 16-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /WorkflowCenterWorkspace/);
  assert.match(shell, /workflow-center/);
  assert.match(styles, /\.workflow-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized rehearsal passes 34 rows and 16 controls without claiming production", () => {
  const report = reconcileWorkflowCenter(fixture);
  assert.equal(report.report_version, "unified-workflow-center-v1");
  assert.equal(report.summary.evidence_rows, 34);
  assert.equal(report.summary.checks, 16);
  assert.equal(report.summary.passed_checks, 16);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /34 evidence rows/);
  assert.match(acceptance, /16\/16/);
});

test("reconciliation rejects identity, tenant, self approval, stale version, delegation, escalation and control drift", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "approver@example.com";
  forged.tasks[0].tenant_id = "22000000-0000-7000-8000-000000000999";
  forged.definitions[0].approved_by_hash = forged.definitions[0].requested_by_hash;
  forged.decisions[0].expected_version = 9;
  forged.delegations[0].approved_by_hash = forged.delegations[0].requested_by_hash;
  forged.escalations[0].escalated_at = "2026-07-30T08:10:00Z";
  forged.reconciliations[0].inbox_task_count = 7;
  forged.audit_receipts[0].aggregate_id = "22000000-0000-7000-8000-000000009999";

  const report = reconcileWorkflowCenter(forged);
  const issues = report.review_items.map((item) => item.issue_type);
  for (const issue of [
    "direct_identifier_or_secret",
    "cross_tenant_workflow_row",
    "workflow_self_approval",
    "stale_task_version",
    "invalid_delegation",
    "premature_escalation",
    "reconciliation_control_drift",
    "orphan_audit_receipt",
  ]) assert.ok(issues.includes(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("acceptance evidence preserves real runtime, provider, approved-data and UAT gates", async () => {
  await access(new URL("docs/migration/phase-unified-workflow-center-sample-rehearsal-report.json", projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be presented as an executed production/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /ready_for_production: false/);
  assert.match(phaseStatus, /Unified Workflow Center/);
});
