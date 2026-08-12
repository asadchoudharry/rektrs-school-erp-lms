import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileOperationalModulesExport } from "../tools/data-reconciliation/reconcile_operational_modules.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  shell,
  workspace,
  delivery,
  migration,
  routes,
  openapi,
  webClient,
  dartClient,
  registerEmployee,
  payroll,
  payrollDecision,
  libraryLoan,
  transportEvent,
  hostelAllocation,
  inventoryMovement,
  visitAction,
  employeeTransition,
  loanReturn,
  visitTransition,
  fixtureText,
] = await Promise.all([
  read("../app/platform-shell.tsx"),
  read("../app/operations-workspace.tsx"),
  read("../app/delivery-data.ts"),
  read("../apps/platform/database/migrations/2026_07_28_070000_create_operational_modules.php"),
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/operations-client.ts"),
  read("../apps/mobile/lib/api/generated/operations_api.dart"),
  read("../apps/platform/app/Domain/Operations/Actions/RegisterEmployee.php"),
  read("../apps/platform/app/Domain/Operations/Actions/PreparePayrollRun.php"),
  read("../apps/platform/app/Domain/Operations/Actions/DecidePayrollRun.php"),
  read("../apps/platform/app/Domain/Operations/Actions/IssueLibraryLoan.php"),
  read("../apps/platform/app/Domain/Operations/Actions/RecordTransportBoardingEvent.php"),
  read("../apps/platform/app/Domain/Operations/Actions/AllocateHostelBed.php"),
  read("../apps/platform/app/Domain/Operations/Actions/RecordInventoryMovement.php"),
  read("../apps/platform/app/Domain/Operations/Actions/RegisterFrontOfficeVisit.php"),
  read("../apps/platform/app/Domain/Operations/Actions/TransitionEmploymentLifecycle.php"),
  read("../apps/platform/app/Domain/Operations/Actions/ReturnLibraryLoan.php"),
  read("../apps/platform/app/Domain/Operations/Actions/TransitionFrontOfficeVisit.php"),
  read("../tools/data-reconciliation/fixtures/smart-school-operational-modules-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Phase 7 workspace routes every operational sidebar domain to one governed surface", () => {
  assert.match(shell, /import OperationsWorkspace/);
  assert.match(shell, /const isOperationalSuite = \["hr", "library", "transport", "hostel", "inventory"\]/);
  assert.match(shell, /<OperationsWorkspace/);
  for (const label of ["People & payroll", "Library", "Transport", "Hostel", "Inventory", "Front office"]) {
    assert.match(workspace, new RegExp(label));
  }
  assert.match(delivery, /title: "Operational modules"[\s\S]*status: "In progress"/);
});

test("operational schema is tenant scoped and forces PostgreSQL RLS on all custody tables", () => {
  for (const table of [
    "employees",
    "employment_lifecycle_events",
    "payroll_periods",
    "payroll_runs",
    "payroll_entries",
    "library_items",
    "library_loans",
    "transport_routes",
    "transport_assignments",
    "transport_boarding_events",
    "hostel_rooms",
    "hostel_allocations",
    "inventory_items",
    "inventory_movements",
    "front_office_visits",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("employee and payroll actions preserve lifecycle, integer money and maker-checker controls", () => {
  assert.match(registerEmployee, /EmploymentLifecycleEvent::query\(\)->create/);
  assert.match(registerEmployee, /employee_registered/);
  assert.match(payroll, /gross_minor/);
  assert.match(payroll, /Net pay must equal gross pay minus deductions/);
  assert.match(payroll, /control_checksum/);
  assert.match(payrollDecision, /Maker-checker control requires a different payroll approver/);
  assert.match(payrollDecision, /lockForUpdate/);
  assert.match(employeeTransition, /Employment cannot transition/);
  assert.match(employeeTransition, /event_key/);
});

test("library, transport, hostel and inventory actions lock custody and reject unsafe transitions", () => {
  assert.match(libraryLoan, /Only an available accession may be issued/);
  assert.match(libraryLoan, /lockForUpdate/);
  assert.match(transportEvent, /where\('event_key'/);
  assert.match(transportEvent, /Transport events require an active rider assignment/);
  assert.match(hostelAllocation, /Room capacity, bed identity and resident overlap must all be clear/);
  assert.match(inventoryMovement, /Inventory movement cannot create negative stock/);
  assert.match(inventoryMovement, /quantity_on_hand/);
  assert.match(loanReturn, /Only an issued or overdue loan may be returned/);
});

test("front-office records use hashes, consent, allowed areas and explicit retention", () => {
  assert.match(visitAction, /visitor_reference_hash/);
  assert.match(visitAction, /contact_reference_hash/);
  assert.match(visitAction, /allowed_areas/);
  assert.match(visitAction, /consent_basis/);
  assert.match(visitAction, /retention_expires_at/);
  assert.doesNotMatch(visitAction, /visitor_name|visitor_phone|visitor_email/);
  assert.match(visitTransition, /checked_in/);
  assert.match(visitTransition, /checked_out/);
});

test("routes, OpenAPI, TypeScript and Flutter clients remain aligned", () => {
  const paths = [
    "/api/v1/operations/employees",
    "/api/v1/operations/employees/",
    "/api/v1/operations/payroll-periods/",
    "/api/v1/operations/payroll-runs/",
    "/api/v1/operations/library-items/",
    "/api/v1/operations/library-loans/",
    "/api/v1/operations/transport-assignments/",
    "/api/v1/operations/hostel-rooms/",
    "/api/v1/operations/inventory-items/",
    "/api/v1/operations/front-office/visits",
    "/api/v1/operations/front-office/visits/",
  ];
  for (const path of paths) {
    const routeNeedle = path.replace("/api/v1/", "").replaceAll("/", "\\/");
    assert.match(routes, new RegExp(routeNeedle.replace(/\\\/$/, "")));
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
  }
  for (const method of [
    "registerEmployee",
    "transitionEmployee",
    "preparePayrollRun",
    "decidePayrollRun",
    "issueLibraryLoan",
    "returnLibraryLoan",
    "recordTransportEvent",
    "allocateHostelBed",
    "recordInventoryMovement",
    "registerFrontOfficeVisit",
    "transitionFrontOfficeVisit",
  ]) {
    assert.match(webClient, new RegExp(method));
    assert.match(dartClient, new RegExp(method));
  }
});

test("sanitized operational reconciliation is deterministic and rehearsal ready", () => {
  const first = reconcileOperationalModulesExport(fixture);
  const second = reconcileOperationalModulesExport(structuredClone(fixture));
  assert.deepEqual(first, second);
  assert.equal(first.summary.source_rows, 29);
  assert.equal(first.summary.passed_checks, 8);
  assert.equal(first.summary.blocking_items, 0);
  assert.equal(first.summary.ready_for_rehearsal, true);
  assert.match(first.source_checksum, /^[a-f0-9]{64}$/);
});

test("reconciliation blocks payroll arithmetic, negative stock, overlaps and direct identifiers", () => {
  const invalid = structuredClone(fixture);
  invalid.payroll_entries[0].net_minor = 95000;
  invalid.inventory_movements[0].balance_after = -1;
  invalid.hostel_allocations.push({
    ...invalid.hostel_allocations[0],
    id: "hostel-allocation-2",
    allocation_key: "hostel-allocation-0002",
  });
  const report = reconcileOperationalModulesExport(invalid);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_payroll_arithmetic"));
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_inventory_balance"));
  assert.ok(report.review_items.some((item) => item.issue_type === "overlapping_hostel_allocation"));

  const pii = structuredClone(fixture);
  pii.front_office_visits[0].visitor_name = "Forbidden direct identifier";
  assert.throws(
    () => reconcileOperationalModulesExport(pii),
    /Direct identifier fields are forbidden/,
  );
});
