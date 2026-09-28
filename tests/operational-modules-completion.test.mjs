import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileOperationalModulesExport } from "../tools/data-reconciliation/reconcile_operational_modules.mjs";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [
  migration,
  routes,
  openapi,
  webClient,
  dartClient,
  workspace,
  delivery,
  recruitment,
  leave,
  payrollExport,
  payrollWorker,
  reservation,
  fine,
  location,
  hostelLeave,
  procurement,
  serviceDesk,
  fixtureText,
  queryController,
  schoolSession,
  sharedSessionModal,
  schoolShell,
  gateProvider,
] = await Promise.all([
  read("../apps/platform/database/migrations/2026_07_28_080000_complete_operational_modules.php"),
  read("../apps/platform/routes/api.php"),
  read("../packages/api-contracts/openapi.yaml"),
  read("../packages/api-contracts/generated/typescript/operations-client.ts"),
  read("../apps/mobile/lib/api/generated/operations_api.dart"),
  read("../app/operations-workspace.tsx"),
  read("../app/delivery-data.ts"),
  read("../apps/platform/app/Domain/Operations/Actions/CreateRecruitmentApplication.php"),
  read("../apps/platform/app/Domain/Operations/Actions/DecideEmployeeLeaveRequest.php"),
  read("../apps/platform/app/Domain/Operations/Actions/QueuePayrollBankExport.php"),
  read("../apps/platform/app/Jobs/Operations/RenderPayrollBankExport.php"),
  read("../apps/platform/app/Domain/Operations/Actions/CreateLibraryReservation.php"),
  read("../apps/platform/app/Domain/Operations/Actions/PostLibraryFineEntry.php"),
  read("../apps/platform/app/Domain/Operations/Actions/RecordTransportLocationEvent.php"),
  read("../apps/platform/app/Domain/Operations/Actions/DecideHostelLeaveRequest.php"),
  read("../apps/platform/app/Domain/Operations/Actions/CreateProcurementRequisition.php"),
  read("../apps/platform/app/Domain/Operations/Actions/RegisterServiceDeskTicket.php"),
  read("../tools/data-reconciliation/fixtures/smart-school-operational-modules-sanitized-sample.json"),
  read("../apps/platform/app/Http/Controllers/Api/V1/Operations/OperationsQueryController.php"),
  read("../app/school-session.tsx"),
  read("../app/shared-school-session-modal.tsx"),
  read("../app/school-app-shell.tsx"),
  read("../apps/platform/app/Providers/AppServiceProvider.php"),
]);
const fixture = JSON.parse(fixtureText);

test("Phase 7 completion schema adds every extended operational boundary with forced tenant RLS", () => {
  for (const table of [
    "recruitment_applications",
    "employee_leave_requests",
    "employee_benefit_enrollments",
    "payroll_bank_export_jobs",
    "library_reservations",
    "library_fine_entries",
    "transport_vehicles",
    "transport_location_events",
    "transport_maintenance_orders",
    "hostel_leave_requests",
    "hostel_welfare_cases",
    "hostel_meal_events",
    "procurement_requisitions",
    "fixed_assets",
    "asset_custody_events",
    "service_desk_tickets",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
});

test("recruitment, leave and benefits preserve pseudonymous evidence and maker-checker controls", () => {
  assert.match(recruitment, /candidate_reference_hash/);
  assert.match(recruitment, /document_bundle_checksum/);
  assert.match(recruitment, /replayed with different candidate evidence/);
  assert.match(leave, /balance_snapshot_minutes/);
  assert.match(leave, /Maker-checker requires a different leave approver/);
  assert.match(migration, /employee_benefit_enrollments/);
  assert.match(migration, /employer_minor/);
  assert.match(migration, /provider_reference_hash/);
});

test("payroll bank exports require approved runs and render through a tenant-aware expiring worker", () => {
  assert.match(payrollExport, /Only an approved payroll run may be exported/);
  assert.match(payrollExport, /Payroll preparer cannot approve the bank export/);
  assert.match(payrollExport, /RenderPayrollBankExport::dispatch/);
  assert.match(payrollWorker, /PostgresTenantScope/);
  assert.match(payrollWorker, /databaseScope->activate/);
  assert.match(payrollWorker, /databaseScope->clear/);
  assert.match(payrollWorker, /artifact_window_expired/);
  assert.match(payrollWorker, /artifact_checksum/);
  assert.match(payrollWorker, /renderer_failed/);
});

test("library reservations and fines are fair, immutable and sign-safe", () => {
  assert.match(reservation, /queue_position/);
  assert.match(reservation, /whereIn\('status', \['queued', 'ready'\]\)/);
  assert.match(fine, /A fine charge must be positive/);
  assert.match(fine, /A waiver or payment must be a negative ledger entry/);
  assert.match(fine, /library\.fine_entry_posted/);
});

test("transport GPS evidence is replay-safe, bounded and retention-aware", () => {
  assert.match(location, /Location evidence requires an active vehicle/);
  assert.match(location, /GPS event identity was replayed with different evidence/);
  for (const token of ["position_geohash", "precision_meters", "retention_expires_at", "payload_checksum"]) {
    assert.match(location, new RegExp(token));
  }
  assert.match(migration, /transport_maintenance_orders/);
});

test("hostel care and procurement use guardian evidence, integer totals and separate decisions", () => {
  assert.match(hostelLeave, /guardian_evidence_hash/);
  assert.match(hostelLeave, /Maker-checker requires a different hostel leave approver/);
  assert.match(procurement, /quantity.*unit_price_minor/);
  assert.match(procurement, /Requisition total must equal the sum of integer line totals/);
  assert.match(procurement, /control checksum does not match/);
  assert.match(migration, /hostel_welfare_cases/);
  assert.match(migration, /hostel_meal_events/);
  assert.match(migration, /asset_custody_events/);
});

test("service desk stores hashes, SLA and retention instead of direct requester content", () => {
  assert.match(serviceDesk, /requester_reference_hash/);
  assert.match(serviceDesk, /summary_checksum/);
  assert.match(serviceDesk, /retention_expires_at/);
  assert.doesNotMatch(serviceDesk, /requester_name|requester_email|description_text/);
});

test("routes, OpenAPI and typed web and Flutter clients stay in parity", () => {
  const paths = [
    "/api/v1/operations/recruitment-applications",
    "/api/v1/operations/leave-requests/",
    "/api/v1/operations/payroll-runs/",
    "/api/v1/operations/library-items/",
    "/api/v1/operations/library-loans/",
    "/api/v1/operations/transport-vehicles/",
    "/api/v1/operations/hostel-leave-requests/",
    "/api/v1/operations/procurement-requisitions",
    "/api/v1/operations/service-desk/tickets",
  ];
  for (const path of paths) {
    assert.match(routes, new RegExp(path.replace("/api/v1/", "").replaceAll("/", "\\/")));
    assert.match(openapi, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(webClient, new RegExp(path.replaceAll("/", "\\/")));
    assert.match(dartClient, new RegExp(path.replaceAll("/", "\\/")));
  }
});

test("seven institution and campus-scoped operations reads stay in route and client parity", () => {
  const reads = ["overview", "people", "library", "transport", "hostel", "inventory", "front-office"];
  for (const path of reads.map((name) => `/api/v1/operations/${name}`)) {
    const expression = new RegExp(path.replaceAll("/", "\\/"));
    assert.match(openapi, expression);
    assert.match(webClient, expression);
    assert.match(dartClient, expression);
  }
  for (const method of ["overview", "people", "library", "transport", "hostel", "inventory", "frontOffice"]) {
    assert.match(queryController, new RegExp(`public function ${method}\\(`));
  }
  assert.match(routes, /Route::get\('operations\/overview'/);
  assert.match(routes, /Route::get\('operations\/front-office'/);
});

test("operations read boundary requires explicit tenant permissions and context", () => {
  for (const permission of ["overview", "people", "library", "transport", "hostel", "inventory", "front_office"]) {
    assert.match(gateProvider, new RegExp(`operations\\.${permission}\\.read`));
  }
  assert.match(queryController, /Institution context is required/);
  assert.match(queryController, /Campus context is required/);
  assert.match(queryController, /institution_id/);
  assert.match(queryController, /campus_id/);
});

test("minimum-disclosure operations reads exclude provider and identity secrets", () => {
  for (const forbidden of [
    "bank_profile_reference", "artifact_path", "artifact_disk", "position_geohash",
    "device_reference_hash", "visitor_reference_hash", "contact_reference_hash",
    "requester_reference_hash", "summary_checksum", "guardian_evidence_hash",
    "destination_reference_hash", "serial_reference_hash",
  ]) {
    assert.doesNotMatch(queryController, new RegExp(`['\"]${forbidden}['\"]`));
  }
  assert.match(queryController, /raw_position_disclosed.*false/);
  assert.match(queryController, /visitor_identity_disclosed.*false/);
});

test("connected operations reuses the memory-only shared school session and never falls back to rehearsal actions", () => {
  assert.match(schoolSession, /school-erp-web-shared-session/);
  assert.match(schoolSession, /The issued token does not match the selected school/);
  assert.doesNotMatch(schoolSession, /localStorage|sessionStorage|indexedDB/);
  assert.match(sharedSessionModal, /Context UUIDs are selected from the authenticated discovery response instead of being typed manually/);
  assert.match(workspace, /useSchoolSession/);
  assert.doesNotMatch(workspace, /connectOperationsRuntime/);
  assert.match(workspace, /No rehearsal records were substituted/);
  assert.match(workspace, /Connected mode never substitutes sample counts or fake custody/);
  assert.match(workspace, /7 API views connected/);
  assert.match(workspace, /Device ingestion only/);
  assert.match(schoolShell, /<OperationsWorkspace activeModule=\{route\.id\}/);
});

test("interactive extended controls and Delivery Center expose the categorical runtime checkpoint", () => {
  assert.match(workspace, /Extended controls/);
  for (const label of [
    "Recruitment pipeline",
    "Leave & benefits",
    "Payroll bank artifact",
    "Reservations & fines",
    "GPS & fleet maintenance",
    "Hostel welfare & meals",
    "Procurement & assets",
    "Service desk",
  ]) {
    assert.match(workspace, new RegExp(label.replace("&", "\\&")));
  }
  assert.match(workspace, /Shared session ready/);
  assert.match(workspace, /Purpose-limited operations boundary/);
  assert.match(delivery, /title: "Operational modules"[\s\S]*status: "In progress"/);
  assert.match(delivery, /Phase 7 runtime acceptance/);
});

test("expanded operational reconciliation is deterministic and rejects invalid extended controls", () => {
  const first = reconcileOperationalModulesExport(fixture);
  const second = reconcileOperationalModulesExport(structuredClone(fixture));
  assert.deepEqual(first, second);
  assert.equal(first.report_version, "phase-7-operational-modules-v2");
  assert.equal(first.summary.blocking_items, 0);
  assert.equal(first.summary.ready_for_rehearsal, true);
  assert.ok(first.summary.source_rows >= 29);

  const invalid = structuredClone(fixture);
  invalid.leave_requests[0].requested_minutes = 999999;
  invalid.library_fine_entries[0].amount_minor = -120;
  invalid.transport_location_events[0].precision_meters = 1;
  invalid.procurement_requisitions[0].line_total_minor = 1;
  const report = reconcileOperationalModulesExport(invalid);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_people_control"));
  assert.ok(report.review_items.some((item) => item.issue_type === "invalid_extended_operational_control"));
});
